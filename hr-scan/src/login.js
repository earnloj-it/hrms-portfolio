// Fresh login every run — bulletproof against session expiry
// ใช้ HMS_USER + HMS_PASS จาก .env login ทุกครั้งก่อนดึงข้อมูล

const { chromium } = require('playwright');
const path = require('path');
const fs = require('fs');

const HMS_BASE = process.env.HMS_BASE || 'https://acme.legacyhr.example';
const LOGS_DIR = path.join(__dirname, '..', 'logs');

class LoginFailedError extends Error {
  constructor(msg) { super(msg); this.name = 'LoginFailedError'; this.code = 'LOGIN_FAILED'; }
}

async function dumpFailScreenshot(page, tag) {
  try {
    fs.mkdirSync(LOGS_DIR, { recursive: true });
    const p = path.join(LOGS_DIR, `login-fail-${tag}-${Date.now()}.png`);
    await page.screenshot({ path: p, fullPage: true });
    console.log(`   📸 saved screenshot → ${p}`);
  } catch {}
}

/**
 * เปิด browser ใหม่ + login → คืน context
 */
// flag ชุด minimal ที่ stable — ห้ามใส่ --disable-software-rasterizer คู่ --disable-gpu
// เพราะจะตัด rasterizer ทั้ง hardware+software จน renderer crash ("Target crashed")
// ตั้งแต่หน้า login (เคยเจอบนเครื่อง DESKTOP-C273OE4 30/05/2569)
// --disable-gpu เดี่ยว ๆ ปลอดภัย (software rasterizer ยังทำงาน) → นิ่งกว่าใน headless Windows
// ลดความถี่ "Target crashed" บนหน้า report ที่หนัก (05/06/2569)
const LAUNCH_ARGS = [
  '--disable-blink-features=AutomationControlled',
  '--disable-dev-shm-usage',   // ไม่มีผลบน Windows แต่กัน OOM ถ้ารันบน Linux
  '--disable-gpu',             // บังคับ software rendering → ลด renderer crash
];

/**
 * เปิด browser + login 1 ครั้ง (ไม่ retry) — ใช้ภายใน openBrowserAndLogin
 */
async function attemptLogin({ headless, user, pass }) {
  const browser = await chromium.launch({ headless, args: LAUNCH_ARGS });
  const ctx = await browser.newContext({
    viewport: { width: 1536, height: 800 },
    acceptDownloads: true,
    userAgent: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
  });
  const page = await ctx.newPage();

  try {
    await page.goto(`${HMS_BASE}/auth/login`, { waitUntil: 'networkidle' });
    await page.waitForTimeout(2000);

    // กรอก username — ใช้ type (เลียนแบบคนพิมพ์) เพื่อ trigger Angular events
    console.log('   → fill username');
    const userInput = page.locator('input[formcontrolname="email"]').first();
    await userInput.waitFor({ state: 'visible', timeout: 15000 });
    await userInput.click();
    await userInput.fill(''); // clear first
    await userInput.type(user, { delay: 30 });

    console.log('   → fill password');
    const passInput = page.locator('input[formcontrolname="password"]').first();
    await passInput.click();
    await passInput.fill('');
    await passInput.type(pass, { delay: 30 });

    // รอให้ Angular update form validation (ปุ่มจะ enable เมื่อ form valid)
    await page.waitForTimeout(800);

    // หา submit button — ลอง multiple strategies
    console.log('   → submit');
    let clicked = false;
    const strategies = [
      () => page.getByRole('button', { name: 'เข้าสู่ระบบ', exact: true }),
      () => page.locator('button:has-text("เข้าสู่ระบบ")').filter({ hasNotText: 'จัดการ' }),
      () => page.locator('button[type="submit"]').filter({ hasText: 'เข้าสู่ระบบ' }),
      () => page.locator('button:is(.mat-raised-button,.mat-mdc-raised-button):has-text("เข้าสู่ระบบ")'),
    ];
    for (const fn of strategies) {
      try {
        const btn = fn().first();
        await btn.waitFor({ state: 'visible', timeout: 5000 });
        await btn.click({ timeout: 5000 });
        clicked = true;
        break;
      } catch {}
    }
    if (!clicked) {
      // fallback: press Enter ในช่อง password
      console.log('   → fallback: press Enter');
      await passInput.press('Enter');
    }

    // รอ navigation ออกจาก /auth/login (สำเร็จ)
    try {
      await page.waitForURL(u => !u.toString().includes('/auth/login'), { timeout: 20000 });
    } catch {
      // ตรวจ error message + screenshot
      await dumpFailScreenshot(page, 'no-nav');
      const errorMsg = await page.locator('mat-error, .error-msg, .ant-form-explain-error, [class*="error"]')
        .filter({ hasText: /รหัสผ่าน|user|password|ไม่ถูก|ผิด|invalid/i })
        .first().textContent({ timeout: 1000 }).catch(() => null);
      throw new LoginFailedError(`Login ไม่ navigate ออก /auth/login — ${errorMsg || 'ดู screenshot ใน logs/'}`);
    }

    await page.waitForLoadState('networkidle', { timeout: 10000 }).catch(() => {});
    await page.waitForTimeout(1000);

    if (page.url().includes('/auth/login')) {
      await dumpFailScreenshot(page, 'still-login');
      throw new LoginFailedError('Login redirect กลับ login page — credential อาจไม่ถูก');
    }
    console.log(`   ✅ logged in → ${page.url()}`);

    await page.close();
    return { browser, ctx };
  } catch (e) {
    await dumpFailScreenshot(page, 'exception').catch(() => {});
    await browser.close();
    throw e;
  }
}

/**
 * เปิด browser + login พร้อม retry 1 ครั้งถ้าเจอ renderer crash
 * (credential ผิดจะ throw ทันที ไม่ retry เปลือง)
 */
async function openBrowserAndLogin({ headless = true } = {}) {
  const user = process.env.HMS_USER;
  const pass = process.env.HMS_PASS;
  if (!user || !pass) {
    throw new LoginFailedError('ต้องตั้ง HMS_USER และ HMS_PASS ใน .env');
  }

  console.log('🔐 Login legacyhr (fresh)...');
  let lastErr;
  for (let attempt = 1; attempt <= 2; attempt++) {
    try {
      return await attemptLogin({ headless, user, pass });
    } catch (e) {
      lastErr = e;
      const isCrash = /crash/i.test(e.message || '');
      // login ผิดจริง (credential) → ไม่ต้อง retry
      if (e instanceof LoginFailedError && !isCrash) throw e;
      if (attempt >= 2) break;
      console.warn(`   ⚠️  login attempt ${attempt} ล้มเหลว (${(e.message || '').split('\n')[0]}) → relaunch retry`);
      await new Promise(r => setTimeout(r, 3000));
    }
  }
  throw lastErr;
}

module.exports = { openBrowserAndLogin, LoginFailedError };
