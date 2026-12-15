// Scrape shift schedule for a specific date
// /salary/time/time-improve → tab "จัดการกะการทำงาน-วันหยุด" → ค้นหา → paginate

const HMS_BASE = process.env.HMS_BASE || 'https://acme.legacyhr.example';
const SHIFT_PATH = '/salary/time/time-improve';

class SessionExpiredError extends Error {
  constructor(msg) { super(msg); this.name = 'SessionExpiredError'; this.code = 'SESSION_EXPIRED'; }
}

/**
 * ดึงตารางกะของวัน targetDate (เดือนเดียวกัน)
 * Return: Map<empId, { empId, name, status, shift }>
 *   status: "วันทำงาน" | "วันหยุดพนักงาน" | "วันหยุดนักขัตฤกษ์" | "..."
 */
async function fetchShiftsForDate({ ctx, targetDate }) {
  const page = await ctx.newPage();

  try {
    console.log(`→ goto shift page`);
    await page.goto(`${HMS_BASE}${SHIFT_PATH}`, { waitUntil: 'domcontentloaded', timeout: 30000 });
    await page.waitForTimeout(2000);

    if (page.url().includes('/auth/login')) {
      throw new SessionExpiredError('Session legacyhr หมดอายุ');
    }
    const loginModal = await page.locator('#login-form-wrapper, input[type=password]').count();
    if (loginModal > 0) {
      throw new SessionExpiredError('Session legacyhr หมดอายุ');
    }

    // คลิกแท็บ "จัดการกะการทำงาน-วันหยุด" (tab ที่ 3)
    console.log(`→ click tab 3`);
    const tab3 = page.locator('.mat-tab-label, .mat-mdc-tab, [role=tab]').filter({ hasText: 'จัดการกะการทำงาน-วันหยุด' }).first();
    await tab3.waitFor({ state: 'visible', timeout: 15000 });
    await tab3.click();
    await page.waitForTimeout(1500);

    // คลิกค้นหา (default = เดือนปัจจุบัน)
    console.log(`→ click ค้นหา`);
    const searchBtn = page.locator('button:is(.mat-raised-button,.mat-mdc-raised-button).mat-accent', { hasText: 'ค้นหา' })
      .or(page.locator('a:is(.mat-raised-button,.mat-mdc-raised-button).mat-accent', { hasText: 'ค้นหา' }))
      .or(page.locator('button', { hasText: 'ค้นหา' }));
    await searchBtn.first().click();
    await page.waitForLoadState('networkidle', { timeout: 30000 });
    await page.waitForTimeout(2500);

    // วันที่ target ในรูป DD/MM
    const targetStr = targetDate.format('DD/MM');
    console.log(`   target date = ${targetStr}`);

    // Loop pagination เก็บ shifts ทุก page
    const allShifts = new Map();
    let pageNum = 1;
    while (true) {
      const data = await page.evaluate((dateStr) => {
        // หา column index ของวัน target ใน date headers (เรียงตามวัน 1-31)
        const ths = [...document.querySelectorAll('th')];
        const dateHeaders = ths.filter(th => /\d{1,2}\/\d{1,2}/.test((th.innerText || '')));
        const headerTexts = dateHeaders.map(th => (th.innerText || '').trim().replace(/\s+/g, ' '));
        // ลอง match หลาย format: "25/05", "25/5", "25" (เผื่อ legacyhr เปลี่ยน)
        const [tgtDay, tgtMon] = dateStr.split('/');
        let dayIdx = dateHeaders.findIndex(th => (th.innerText || '').includes(dateStr));
        if (dayIdx === -1) {
          // ลอง strip leading-zero: "25/05" → "25/5"
          const alt = `${parseInt(tgtDay, 10)}/${parseInt(tgtMon, 10)}`;
          dayIdx = dateHeaders.findIndex(th => (th.innerText || '').includes(alt));
        }
        if (dayIdx === -1) {
          return { error: `ไม่พบ column วันที่ ${dateStr}`, headers: headerTexts, rows: [] };
        }

        // โครงสร้าง row: [meta...][day1_shift, day1_status, day2_shift, day2_status, ...]
        // meta = รหัส, ชื่อ, (บริษัท, ฝ่าย, ตำแหน่ง — legacyhr เพิ่ม/ลบได้)
        // → หา offset ของ pair แรกแบบ dynamic ต่อแถว: index ของ status cell แรก
        //   (cell ที่ขึ้นต้น 'วันทำงาน'/'วันหยุด') = day แรกที่แสดง (dayIdx 0)
        //   status ของ dayIdx = s0 + dayIdx*2 ; shift = s0 - 1 + dayIdx*2
        // เดิม hardcode offset 2 → พังเมื่อ legacyhr เพิ่ม 3 คอลัมน์ (19 มิ.ย. 2569)
        const empRows = [...document.querySelectorAll('tr')].filter(tr =>
          /^\s*\d{4,6}\s/.test((tr.innerText || '').trim().slice(0, 10))
        );

        const rows = empRows.map(tr => {
          const cells = [...tr.querySelectorAll('td')];
          let s0 = -1;
          for (let i = 1; i < cells.length; i++) {
            if (/^(วันทำงาน|วันหยุด)/.test((cells[i]?.innerText || '').trim())) { s0 = i; break; }
          }
          const statusIdx = s0 === -1 ? -1 : s0 + dayIdx * 2;
          const shiftIdx = s0 === -1 ? -1 : s0 - 1 + dayIdx * 2;
          return {
            empId: (cells[0]?.innerText || '').trim(),
            name: (cells[1]?.innerText || '').trim(),
            shift: (cells[shiftIdx]?.innerText || '').trim(),
            status: (cells[statusIdx]?.innerText || '').trim(),
          };
        });
        return { rows };
      }, targetStr);

      if (data.error) {
        console.warn(`   ⚠️  ${data.error}`);
        if (data.headers) {
          console.warn(`   headers found (${data.headers.length}): ${data.headers.slice(0, 12).join(' | ')}${data.headers.length > 12 ? ' ...' : ''}`);
        }
        break;
      }
      console.log(`   page ${pageNum}: ${data.rows.length} rows`);
      for (const r of data.rows) {
        if (r.empId) allShifts.set(r.empId, r);
      }

      // ตรวจปุ่ม next
      const nextDisabled = await page.locator('.ant-pagination-next').getAttribute('aria-disabled').catch(() => 'true');
      if (nextDisabled === 'true' || pageNum >= 20) break;
      const nextBtn = page.locator('.ant-pagination-next:not(.ant-pagination-disabled) a, .ant-pagination-next:not(.ant-pagination-disabled) button').first();
      if (await nextBtn.count() === 0) break;
      await nextBtn.click();
      await page.waitForTimeout(1500);
      pageNum++;
    }

    // สรุปการกระจายของสถานะกะ — ช่วยจับเคส "ตารางกะวันนั้นยังไม่กรอก"
    // (ช่องสถานะว่าง → ทุกแถวอ่านได้ '' = ไม่ใช่วันทำงาน → expected=0 ผิด)
    const statusDist = new Map();
    for (const r of allShifts.values()) {
      const key = r.status === '' ? '(ว่าง)' : r.status;
      statusDist.set(key, (statusDist.get(key) || 0) + 1);
    }
    const distStr = [...statusDist.entries()].map(([k, v]) => `${k}=${v}`).join('  ');
    console.log(`   total shifts = ${allShifts.size}  | status: ${distStr}`);
    const workdayCount = statusDist.get('วันทำงาน') || 0;
    if (workdayCount === 0 && allShifts.size > 0) {
      console.warn(`   ⚠️  ไม่มีแถวไหน status='วันทำงาน' เลย (ดู status dist ข้างบน) — legacyhr อาจเปลี่ยนรูปแบบ/คอลัมน์ตารางกะ เช่นช่องนี้กลายเป็นรหัสกะ (WC001...) → column offset ใน fetch-shifts ต้อง re-map. ตอนนี้ absent.js จะ fall back (Mon-Sat assumption)`);
    }
    return allShifts;
  } finally {
    await page.close();
  }
}

/**
 * ใครต้องเข้างานวันนี้ (status === "วันทำงาน")
 */
function getExpectedWorking(shiftsMap) {
  const expected = [];
  for (const [empId, info] of shiftsMap.entries()) {
    if (info.status === 'วันทำงาน') expected.push(empId);
  }
  return expected;
}

module.exports = { fetchShiftsForDate, getExpectedWorking, SessionExpiredError };
