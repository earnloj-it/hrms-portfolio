// Playwright: scrape leave (ลางาน) page for "who is on leave today"
// URL: /salary/documents/time-leave
// รับ ctx จาก login.js (ctx เปิด/ปิดที่ run.js)
const HMS_BASE = process.env.HMS_BASE || 'https://acme.legacyhr.example';
const LEAVE_PATH = '/salary/documents/time-leave';

class SessionExpiredError extends Error {
  constructor(msg) { super(msg); this.name = 'SessionExpiredError'; this.code = 'SESSION_EXPIRED'; }
}

/**
 * ดึง raw rows ทั้งหมดจากหน้า leave (status=อนุมัติ, ปีปัจจุบัน)
 * คืนค่าเป็น array of { header, detail } strings — จะ parse ใน parse-leave.js
 */
async function fetchLeaveRows({ ctx, targetDate }) {
  const page = await ctx.newPage();

  try {
    console.log(`→ goto leave page`);
    // domcontentloaded แทน networkidle — หน้า SPA ของ legacyhr ยิง request ไม่หยุด
    // ทำให้ networkidle รอจน renderer crash ("Page crashed"). retry 1 ครั้งถ้า crash
    let goOk = false;
    for (let attempt = 1; attempt <= 2 && !goOk; attempt++) {
      try {
        await page.goto(`${HMS_BASE}${LEAVE_PATH}`, { waitUntil: 'domcontentloaded', timeout: 30000 });
        goOk = true;
      } catch (e) {
        if (attempt === 2) throw e;
        console.warn(`   ⚠️  goto leave ล้มเหลว (${e.message}) → retry`);
        await page.waitForTimeout(2000);
      }
    }
    await page.waitForTimeout(1500);

    if (page.url().includes('/auth/login')) {
      throw new SessionExpiredError('Session legacyhr หมดอายุ');
    }
    const loginModal = await page.locator('#login-form-wrapper, input[type=password]').count();
    if (loginModal > 0) {
      throw new SessionExpiredError('Session legacyhr หมดอายุ (login modal)');
    }

    // รอ controls โหลด
    const searchBtn = page.locator('button:is(.mat-raised-button,.mat-mdc-raised-button).mat-accent', { hasText: 'ค้นหา' })
      .or(page.locator('a:is(.mat-raised-button,.mat-mdc-raised-button).mat-accent', { hasText: 'ค้นหา' }));
    await searchBtn.first().waitFor({ state: 'visible', timeout: 20000 });

    // เปลี่ยนสถานะการอนุมัติ → "อนุมัติ"
    console.log(`→ set สถานะการอนุมัติ = อนุมัติ`);
    const statusSelect = page.locator('nz-select, .ant-select').filter({
      has: page.locator('.ant-select-selection-item', { hasText: 'รออนุมัติ' })
    }).first();
    await statusSelect.click();
    // ต้องรอ option render + เผื่อ whitespace รอบข้อความ (legacyhr อัปเดต UI 22/09/2569)
    const approvedOpt = page.locator('.ant-select-item-option').filter({ hasText: /^\s*อนุมัติ\s*$/ }).first();
    await approvedOpt.waitFor({ state: 'visible', timeout: 15000 });
    await approvedOpt.click();
    await page.waitForTimeout(500);

    // คลิก ค้นหา
    console.log(`→ click ค้นหา`);
    await searchBtn.first().click();
    await page.waitForLoadState('networkidle', { timeout: 30000 });
    await page.waitForTimeout(1500);

    // เก็บ rows ทั้งหมดทุกหน้า — loop pagination
    const allPairs = [];
    let pageNum = 1;
    while (true) {
      const pairs = await page.evaluate(() => {
        const trs = [...document.querySelectorAll('tr')];
        const headerRe = /^\s*\d{4,6}\s*:.*แผนก\s*:/;
        const detailRe = /ยื่นขอ\s*["“]/;
        const result = [];
        let currentHeader = null;
        for (const tr of trs) {
          const text = (tr.innerText || '').replace(/\s+/g, ' ').trim();
          if (headerRe.test(text)) {
            currentHeader = text;
          } else if (currentHeader && detailRe.test(text)) {
            result.push({ header: currentHeader, detail: text });
          }
        }
        return result;
      });
      console.log(`   page ${pageNum}: ${pairs.length} leave detail rows`);
      allPairs.push(...pairs);

      const nextBtn = page.locator('.ant-pagination-next:not(.ant-pagination-disabled) a, .ant-pagination-next:not(.ant-pagination-disabled) button').first();
      const hasNext = await nextBtn.count() > 0 && !(await page.locator('.ant-pagination-next').getAttribute('aria-disabled') === 'true');
      if (!hasNext || pageNum >= 20) break;
      await nextBtn.click();
      await page.waitForTimeout(1500);
      pageNum++;
    }

    return allPairs;
  } finally {
    await page.close();
  }
}

module.exports = { fetchLeaveRows, SessionExpiredError };
