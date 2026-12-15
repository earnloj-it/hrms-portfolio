// One-off: เปิดหน้าตารางกะ legacyhr → screenshot + dump โครงสร้างตาราง
// รัน: node inspect-shifts.js
require('dotenv').config({ path: require('path').join(__dirname, '.env') });
const path = require('path');
const fs = require('fs');
const { openBrowserAndLogin } = require('./src/login');

const HMS_BASE = process.env.HMS_BASE || 'https://acme.legacyhr.example';
const SHIFT_PATH = '/salary/time/time-improve';
const LOGS = path.join(__dirname, 'logs');

(async () => {
  const { browser, ctx } = await openBrowserAndLogin({ headless: true });
  const page = await ctx.newPage();
  try {
    console.log('→ goto shift page');
    await page.goto(`${HMS_BASE}${SHIFT_PATH}`, { waitUntil: 'domcontentloaded', timeout: 30000 });
    await page.waitForTimeout(2000);

    console.log('→ click tab "จัดการกะการทำงาน-วันหยุด"');
    const tab3 = page.locator('.mat-tab-label, [role=tab]').filter({ hasText: 'จัดการกะการทำงาน-วันหยุด' }).first();
    await tab3.waitFor({ state: 'visible', timeout: 15000 });
    await tab3.click();
    await page.waitForTimeout(1500);

    console.log('→ click ค้นหา');
    const searchBtn = page.locator('button.mat-raised-button.mat-accent', { hasText: 'ค้นหา' })
      .or(page.locator('a.mat-raised-button.mat-accent', { hasText: 'ค้นหา' }))
      .or(page.locator('button', { hasText: 'ค้นหา' }));
    await searchBtn.first().click();
    await page.waitForLoadState('networkidle', { timeout: 30000 });
    await page.waitForTimeout(2500);

    fs.mkdirSync(LOGS, { recursive: true });
    const shot = path.join(LOGS, 'shift-inspect.png');
    await page.screenshot({ path: shot, fullPage: true });
    console.log(`📸 screenshot → ${shot}`);

    const dump = await page.evaluate(() => {
      // หาตารางที่มีแถวพนักงาน (tr ที่ขึ้นต้นด้วยรหัส 4-6 หลัก)
      const empRow = [...document.querySelectorAll('tr')].find(tr =>
        /^\s*\d{4,6}\s/.test((tr.innerText || '').trim().slice(0, 10)));
      const table = empRow ? empRow.closest('table') : null;

      // header rows ทั้งหมดของตาราง
      const headerRows = table
        ? [...table.querySelectorAll('thead tr')].map(tr =>
            [...tr.querySelectorAll('th,td')].map((c, i) => ({ i, t: (c.innerText || '').trim().replace(/\s+/g, ' ') })))
        : [];

      // ทุก th ทั้งเอกสารที่เป็นวันที่ (แบบที่ fetch-shifts ใช้)
      const allTh = [...document.querySelectorAll('th')];
      const dateTh = allTh
        .map((th, gi) => ({ gi, t: (th.innerText || '').trim().replace(/\s+/g, ' ') }))
        .filter(o => /\d{1,2}\/\d{1,2}/.test(o.t));

      // 2 แถวพนักงานตัวอย่าง — dump ทุกเซลล์ index:text
      const bodyRows = table ? [...table.querySelectorAll('tbody tr')] : [];
      const sample = bodyRows.slice(0, 2).map(tr =>
        [...tr.querySelectorAll('td')].map((c, i) => ({ i, t: (c.innerText || '').trim().replace(/\s+/g, ' ') })));

      // ในแถวตัวอย่างแรก — ช่องไหนมี 'วันทำงาน'/'วันหยุด' และช่องไหนเป็นรหัสกะ WC###
      const first = sample[0] || [];
      const statusCells = first.filter(c => /วันทำงาน|วันหยุด/.test(c.t)).map(c => c.i);
      const codeCells = first.filter(c => /^[A-Z]{1,3}\d{2,}/.test(c.t)).map(c => ({ i: c.i, t: c.t }));

      return {
        nCols: first.length,
        dateThCount: dateTh.length,
        dateTh: dateTh.slice(0, 40),
        headerRows: headerRows.map(r => r.slice(0, 40)),
        sample,
        statusCells,
        codeCells,
      };
    });

    console.log('\n──── DUMP ────');
    console.log(`จำนวนคอลัมน์ในแถวพนักงาน (td) = ${dump.nCols}`);
    console.log(`th วันที่ทั้งเอกสาร = ${dump.dateThCount}`);
    console.log('\nth วันที่ (gi=global th index, t=text):');
    for (const d of dump.dateTh) console.log(`  [${d.gi}] ${d.t}`);
    console.log('\nheader rows ของตาราง (i=cell index in row):');
    dump.headerRows.forEach((r, ri) => {
      console.log(`  header row ${ri}:`);
      for (const c of r) console.log(`     [${c.i}] ${c.t}`);
    });
    console.log('\nแถวพนักงานตัวอย่าง (i=td index):');
    dump.sample.forEach((r, ri) => {
      console.log(`  emp row ${ri}:`);
      for (const c of r) console.log(`     [${c.i}] ${c.t}`);
    });
    console.log(`\nช่องที่มี 'วันทำงาน/วันหยุด' (td index): ${JSON.stringify(dump.statusCells)}`);
    console.log(`ช่องรหัสกะ WC### (td index): ${JSON.stringify(dump.codeCells)}`);
    console.log('──────────────\n');
  } finally {
    await browser.close().catch(() => {});
  }
})().catch(e => { console.error('❌', e.message); process.exit(1); });
