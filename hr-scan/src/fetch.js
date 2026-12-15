// Playwright: รับ ctx จาก login.js → set date range → click ค้นหา → click EXCEL → click excel → download
const path = require('path');
const fs = require('fs');

const HMS_BASE = process.env.HMS_BASE || 'https://acme.legacyhr.example';
const HMS_REPORT_PATH = process.env.HMS_REPORT_PATH || '/report/report-time-approve';

class SessionExpiredError extends Error {
  constructor(msg) { super(msg); this.name = 'SessionExpiredError'; this.code = 'SESSION_EXPIRED'; }
}

/**
 * ปิด ng-zorro/cdk overlay ที่ค้างเปิด (เช่น date picker panel) ให้แน่ใจก่อนคลิกอย่างอื่น
 * legacyhr ใช้ nz-date-picker — หลังพิมพ์วันที่ panel จะค้างเปิด + transparent backdrop
 * (.cdk-overlay-backdrop) คลุมทั้งหน้า บังปุ่มค้นหา → ต้อง dismiss ก่อน
 */
async function dismissOverlay(page) {
  const backdrop = page.locator('.cdk-overlay-backdrop.cdk-overlay-backdrop-showing');
  for (let i = 0; i < 3; i++) {
    if (!(await backdrop.count())) return;
    await page.keyboard.press('Escape').catch(() => {});
    // คลิก backdrop เพื่อบังคับปิด panel (ng-zorro ปิดเมื่อคลิกนอก panel)
    await backdrop.first().click({ timeout: 1500, force: true }).catch(() => {});
    if (await backdrop.waitFor({ state: 'detached', timeout: 3000 }).then(() => true).catch(() => false)) {
      return;
    }
  }
}

/**
 * กันส่งรายงานผิดวัน: ถ้าใน Excel มีวันที่ DD/MM/YYYY ที่ไม่ใช่ targetDate → throw
 * (ไฟล์ว่าง/ไม่มีวันที่เลย = ผ่าน เช่น วันอาทิตย์ไม่มีใครสแกน)
 */
function assertXlsxDate(xlsxPath, targetDate) {
  const XLSX = require('xlsx');
  const wb = XLSX.readFile(xlsxPath);
  const want = targetDate.format('DD/MM/YYYY');
  const found = new Set();
  for (const name of wb.SheetNames) {
    const rows = XLSX.utils.sheet_to_json(wb.Sheets[name], { header: 1, raw: false });
    for (const r of rows) for (const c of r) {
      const m = String(c ?? '').match(/\b(\d{2})\/(\d{2})\/(\d{4})\b/);
      if (m) found.add(m[0]);
    }
  }
  const wrong = [...found].filter(d => d !== want);
  if (wrong.length) {
    throw new Error(`Excel ได้ข้อมูลผิดวัน: ต้องการ ${want} แต่เจอ ${wrong.slice(0, 3).join(', ')}`);
  }
}

/**
 * รับ ctx ที่ login เสร็จแล้ว → ดึง Excel
 * ตัว ctx จัดการ open/close ที่ run.js (เพื่อ reuse ระหว่าง fetch.js + fetch-leave.js)
 */
async function fetchAttendanceXlsx({ ctx, targetDate, outDir }) {
  fs.mkdirSync(outDir, { recursive: true });
  const page = await ctx.newPage();

  // legacyhr UI ใหม่ (22/09/2569): nz-range-picker ไม่รับวันที่ที่พิมพ์เข้า model
  // → ช่องแสดง 22/09 แต่ request ยังส่ง date_from/date_to = วันนี้
  // แก้ที่ request ตรง ๆ: เขียนทับ date_from/date_to ของ export_time_attendance เป็น targetDate
  const isoDate = targetDate.format('YYYY-MM-DD');
  await page.route('**/api-web.php', async (route) => {
    const req = route.request();
    const body = req.postData() || '';
    if (req.method() !== 'POST' || !body.includes('export_time_attendance')) return route.continue();
    try {
      const json = JSON.parse(body);
      json.date_from = isoDate;
      json.date_to = isoDate;
      return route.continue({ postData: JSON.stringify(json) });
    } catch {
      return route.continue();
    }
  });

  try {
    console.log(`→ goto report page`);
    await page.goto(`${HMS_BASE}${HMS_REPORT_PATH}`, { waitUntil: 'networkidle' });
    await page.waitForTimeout(1500);

    // safety check — ถ้า login expired ตอน fetch (rare แต่เป็นไปได้)
    if (page.url().includes('/auth/login')) {
      throw new SessionExpiredError('Session legacyhr หมดอายุระหว่างทำงาน');
    }
    const loginModal = await page.locator('#login-form-wrapper, input[type=password]').count();
    if (loginModal > 0) {
      throw new SessionExpiredError('Session legacyhr หมดอายุ (เจอ login modal)');
    }

    // รอ controls โหลด
    const searchBtn = page.locator('a:is(.mat-raised-button,.mat-mdc-raised-button).mat-accent', { hasText: 'ค้นหา' });
    await searchBtn.waitFor({ state: 'visible', timeout: 40000 });

    // ตั้ง date range (เป็น targetDate ทั้งสองช่อง)
    const startDate = page.locator('input[placeholder="Start Time"]');
    const endDate = page.locator('input[placeholder="End Time"]');
    const dateStr = targetDate.format('DD/MM/YYYY');
    console.log(`→ set date = ${dateStr}`);

    for (const el of [startDate, endDate]) {
      await el.click();
      await el.fill('');
      await el.type(dateStr, { delay: 20 });
      await page.keyboard.press('Enter');   // ยืนยันวันที่ → ng-zorro panel ปิดเอง
      await page.keyboard.press('Escape');  // เผื่อ panel ยังค้าง
      await dismissOverlay(page);           // กัน backdrop ค้างคลุมหน้าจอ
    }

    // ปิด overlay ที่อาจค้างก่อนกดค้นหา (root cause ของ timeout 24/06/2026)
    await dismissOverlay(page);

    // ค้นหา
    console.log(`→ click ค้นหา`);
    await searchBtn.scrollIntoViewIfNeeded().catch(() => {});
    try {
      await searchBtn.click({ timeout: 8000 });
    } catch (e) {
      // ยังมีอะไรบัง pointer อยู่ → ปิด overlay อีกรอบแล้ว force-click
      console.warn(`   ⚠️  ค้นหาคลิกปกติไม่ได้ (${(e.message || '').split('\n')[0]}) → dismiss overlay + force-click`);
      await dismissOverlay(page);
      await searchBtn.click({ force: true });
    }
    await page.waitForLoadState('networkidle', { timeout: 30000 });
    await page.waitForTimeout(2500);

    // คลิก EXCEL → menu item ตัวแรก (format 1)
    console.log(`→ click EXCEL → excel`);
    const excelTrigger = page.locator('a:is(.mat-menu-trigger,.mat-mdc-menu-trigger):is(.mat-raised-button,.mat-mdc-raised-button)', { hasText: 'EXCEL' });
    await excelTrigger.click();
    const excelMenuItem = page.locator('button:is(.mat-menu-item,.mat-mdc-menu-item)').filter({ hasText: /^\s*excel\s*$/ }).first();
    await excelMenuItem.waitFor({ state: 'visible', timeout: 5000 });

    const [download] = await Promise.all([
      page.waitForEvent('download', { timeout: 60000 }),
      excelMenuItem.click(),
    ]);

    const outPath = path.join(outDir, `${targetDate.format('YYYY-MM-DD')}.xlsx`);
    await download.saveAs(outPath);
    assertXlsxDate(outPath, targetDate);
    console.log(`✅ saved → ${outPath}`);
    return outPath;
  } finally {
    await page.close();
  }
}

module.exports = { fetchAttendanceXlsx, SessionExpiredError };
