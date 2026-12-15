// Main entry — runs daily via Windows Task Scheduler at 09:15
require('dotenv').config({ path: require('path').join(__dirname, '..', '.env') });
const path = require('path');
const fs = require('fs');
const os = require('os');
const dayjs = require('dayjs');
const customParseFormat = require('dayjs/plugin/customParseFormat');
dayjs.extend(customParseFormat);

const { openBrowserAndLogin, LoginFailedError } = require('./login');
const { fetchAttendanceXlsx, SessionExpiredError } = require('./fetch');
const { fetchLeaveRows } = require('./fetch-leave');
const { fetchEmployees } = require('./fetch-employees');
const { fetchShiftsForDate } = require('./fetch-shifts');
const { parseAttendance, summarize } = require('./parse');
const { parseLeaveRows, filterActiveOnDate } = require('./parse-leave');
const { computeAbsent } = require('./absent');
const { formatMessage } = require('./format');
const { pushToLine, pushAdminAlert } = require('./line');

const args = process.argv.slice(2);
const DRY_RUN = process.env.DRY_RUN === 'true' || args.includes('--dry-run');
const SKIP_FETCH = args.includes('--skip-fetch');
// ส่งย้อนหลังวันที่ระบุ: node src/run.js --date=2026-09-22
const DATE_ARG = (args.find(a => a.startsWith('--date=')) || '').slice('--date='.length);
const OUT_DIR = path.resolve(__dirname, '..', process.env.OUT_DIR || './data');
const REPORT_DATE_MODE = (process.env.REPORT_DATE || 'today').toLowerCase();
const LATE_CUTOFF = process.env.LATE_CUTOFF || '08:00';
// กรณีพิเศษเข้างานไม่ตรงเวลาปกติ — format: "empId=HH:MM,empId=HH:MM"
const SPECIAL_CUTOFFS = Object.fromEntries(
  (process.env.SPECIAL_LATE_CUTOFFS || '')
    .split(',')
    .map(s => s.trim())
    .filter(Boolean)
    .map(pair => pair.split('=').map(x => x.trim()))
    .filter(([id, t]) => id && /^\d{1,2}:\d{2}$/.test(t || ''))
);

function logStart() {
  const now = dayjs();
  console.log('━'.repeat(60));
  console.log(`🕘 ${now.format('YYYY-MM-DD HH:mm:ss')} — HR Scan LINE notifier`);
  console.log(`   Mode: ${REPORT_DATE_MODE}  | Late cutoff: ${LATE_CUTOFF}  | Dry-run: ${DRY_RUN}`);
  console.log('━'.repeat(60));
}

async function sendAdminAlert(subject, detail) {
  if (DRY_RUN) {
    console.log(`🟡 [DRY_RUN] would alert admin: ${subject}`);
    return;
  }
  try {
    const text =
      `⚠️ HR Scan LINE — ${subject}\n` +
      `เครื่อง: ${os.hostname()}\n` +
      `เวลา: ${dayjs().format('YYYY-MM-DD HH:mm:ss')}\n\n` +
      `${detail}`;
    await pushAdminAlert({
      token: process.env.LINE_CHANNEL_TOKEN,
      adminUserId: process.env.LINE_ADMIN_USER_ID,
      groupId: process.env.LINE_GROUP_ID,
      text,
    });
    console.log('📨 admin alert sent');
  } catch (e) {
    console.error('⚠️  ส่ง admin alert ไม่ได้:', e.message);
  }
}

/**
 * แจ้งกลุ่มว่าวันนี้ดึงข้อมูลไม่ได้ — ส่งแค่ 1 ครั้งต่อวัน (กันรันซ้ำแล้วสแปมกลุ่ม)
 * ส่งเฉพาะรอบวันนี้ ไม่ส่งตอน dry-run / ส่งย้อนหลัง
 */
async function sendGroupFailNotice(targetDate) {
  if (DRY_RUN || !targetDate || !targetDate.isSame(dayjs(), 'day')) return;
  const marker = path.resolve(__dirname, '..', 'logs', `.group-fail-notice-${targetDate.format('YYYY-MM-DD')}`);
  if (fs.existsSync(marker)) {
    console.log('ℹ️  แจ้งกลุ่มไปแล้ววันนี้ → ไม่ส่งซ้ำ');
    return;
  }
  try {
    const thDate = `${targetDate.format('DD/MM/')}${targetDate.year() + 543}`;
    await pushToLine({
      token: process.env.LINE_CHANNEL_TOKEN,
      groupId: process.env.LINE_GROUP_ID,
      text: `⚠️ ไม่สามารถดึงข้อมูลสแกนนิ้ววันที่ ${thDate} ได้\nรายงานวันนี้จะล่าช้า ทีม IT กำลังตรวจสอบ`,
    });
    fs.mkdirSync(path.dirname(marker), { recursive: true });
    fs.writeFileSync(marker, dayjs().format('YYYY-MM-DD HH:mm:ss'));
    console.log('📨 group fail notice sent');
  } catch (e) {
    console.error('⚠️  แจ้งกลุ่มไม่ได้:', e.message);
  }
}

let target = null; // hoist ไว้ให้ .catch() รู้ว่ารอบนี้เป็นวันไหน

(async () => {
  logStart();

  target = REPORT_DATE_MODE === 'yesterday' ? dayjs().subtract(1, 'day') : dayjs();
  if (DATE_ARG) {
    target = dayjs(DATE_ARG, 'YYYY-MM-DD', true);
    if (!target.isValid()) throw new Error(`--date ไม่ถูกต้อง: "${DATE_ARG}" (ใช้รูปแบบ YYYY-MM-DD)`);
  }
  const isBackfill = !target.isSame(dayjs(), 'day');
  console.log(`📅 Target date: ${target.format('YYYY-MM-DD (ddd)')}`);

  // โหมด skip-fetch สำหรับ test parser (ไม่ต้อง login)
  if (SKIP_FETCH) {
    let xlsxPath = path.join(OUT_DIR, `${target.format('YYYY-MM-DD')}.xlsx`);
    if (!fs.existsSync(xlsxPath)) {
      const files = fs.readdirSync(OUT_DIR).filter(f => f.endsWith('.xlsx')).sort().reverse();
      if (!files.length) throw new Error(`ไม่พบไฟล์ใน ${OUT_DIR}`);
      xlsxPath = path.join(OUT_DIR, files[0]);
    }
    console.log(`📁 Reuse file: ${xlsxPath}`);
    const parsed = parseAttendance(xlsxPath);
    const summary = summarize(parsed, LATE_CUTOFF, SPECIAL_CUTOFFS);
    const text = formatMessage(summary, target, [], null);
    console.log('\n──── Message preview ────');
    console.log(text);
    console.log('─────────────────────────\n');
    return;
  }

  // login fresh + open context
  let { browser, ctx } = await openBrowserAndLogin({ headless: true });
  let extraBrowser = null; // session สำรอง ถ้า browser หลัก crash กลางทาง
  try {
    // 1. ดึงข้อมูลสแกนนิ้ว — critical path
    //    renderer ของ Chromium บนเครื่องนี้ crash เป็นระยะ ("Target crashed")
    //    ตอนโหลดหน้า report ที่หนัก → ถ้า crash ให้ relaunch + login ใหม่ แล้ว fetch ซ้ำ
    let xlsxPath;
    {
      let lastErr;
      for (let attempt = 1; attempt <= 2; attempt++) {
        try {
          xlsxPath = await fetchAttendanceXlsx({ ctx, targetDate: target, outDir: OUT_DIR });
          break;
        } catch (e) {
          lastErr = e;
          // retry ทั้ง crash และ timeout (หน้า report โหลดช้า/ปุ่มค้นหาไม่ visible — เจอ 10/07/2026)
          // แต่ไม่ retry SessionExpired/Login (ข้อความไม่เข้า regex → throw ออกไป alert ตามเดิม)
          const isRetriable = /crash|context or browser has been closed|page crashed|Timeout\s+\d+ms exceeded/i.test(e.message || '');
          if (!isRetriable || attempt >= 2) throw e;
          console.warn(`   ⚠️  fetch attempt ${attempt} failed (${(e.message || '').split('\n')[0]}) → relaunch + login ใหม่`);
          await browser.close().catch(() => {});
          await new Promise(r => setTimeout(r, 3000));
          ({ browser, ctx } = await openBrowserAndLogin({ headless: true }));
        }
      }
      if (xlsxPath === undefined) throw lastErr;
    }

    console.log(`📊 Parse Excel...`);
    const parsed = parseAttendance(xlsxPath);
    console.log(`   sheet=${parsed.sheetName} records=${parsed.records.length}`);
    const summary = summarize(parsed, LATE_CUTOFF, SPECIAL_CUTOFFS);
    console.log(`   total=${summary.total} onTime=${summary.onTimeCount} late=${summary.lateCount}`);

    // 2. ดึงข้อมูลลาวันนี้ (best-effort)
    let leaveToday = [];
    let leaveOk = false;
    try {
      console.log(`🌴 Fetch leave data...`);
      const rawLeaves = await fetchLeaveRows({ ctx, targetDate: target });
      const allLeaves = parseLeaveRows(rawLeaves);
      leaveToday = filterActiveOnDate(allLeaves, target);
      leaveOk = true;
      console.log(`   leaves: total=${allLeaves.length} active_today=${leaveToday.length}`);
    } catch (e) {
      console.error(`⚠️  ดึงข้อมูลลาไม่ได้ (ข้ามไป): ${e.message}`);
    }

    // 3. ดึง employee master + shift table → คำนวณ absent (best-effort)
    let absentInfo = null;
    const excludeIds = new Set(
      (process.env.EXCLUDE_EMP_IDS || '')
        .split(',')
        .map(s => s.trim())
        .filter(Boolean)
    );
    try {
      // ถ้า browser หลักพังไปแล้ว (page crash จาก step ก่อนหน้า) → เปิด session ใหม่แยก
      // เพื่อให้ขั้นตอนคำนวณขาดงานยังรันต่อได้ ไม่ล้มตามกัน
      let workCtx = ctx;
      if (!browser.isConnected()) {
        console.log('⚠️  browser หลักปิดไปแล้ว → เปิด session ใหม่สำหรับ employee/shift');
        const fresh = await openBrowserAndLogin({ headless: true });
        extraBrowser = fresh.browser;
        workCtx = fresh.ctx;
      }
      console.log(`👥 Fetch employees + shifts...`);
      const employees = await fetchEmployees({ ctx: workCtx });
      // กันรายงานผิดแบบเงียบ: ถ้าได้รายชื่อน้อยผิดปกติ (เช่น 0 คนตอน Legacyhr เปลี่ยน tree 12-18/11/2026)
      // เดิมจะคำนวณได้ "พนักงานทั้งหมด 0 คน / ขาด 0" แล้วส่งเข้ากลุ่มเหมือนปกติ
      // → throw ให้ข้าม absent (ข้อความจะขึ้น ⚠️ ดึงข้อมูลขาดงานไม่ได้) + แจ้ง admin
      const minEmp = parseInt(process.env.HMS_MIN_EMPLOYEES || '20', 10);
      if (employees.length < minEmp) {
        throw new Error(`ได้รายชื่อพนักงานแค่ ${employees.length} คน (< ${minEmp}) — tree อาจโหลดไม่ครบ หรือหน้า Legacyhr เปลี่ยน`);
      }
      const shiftsMap = await fetchShiftsForDate({ ctx: workCtx, targetDate: target });
      absentInfo = computeAbsent({
        employees,
        shiftsMap,
        scanRecords: [...new Map(parsed.records.map(r => [r.empId, r])).values()],
        leaveToday,
        excludeIds,
        targetDate: target,
      });
      const fb = absentInfo.fallbackUsed ? ` (fallback=${absentInfo.fallbackUsed})` : '';
      console.log(`   expected=${absentInfo.expectedCount}/${absentInfo.totalActive}  offDay=${absentInfo.offDayCount}  excluded=${absentInfo.excludedCount}  absent=${absentInfo.absent.length}${fb}`);
    } catch (e) {
      console.error(`⚠️  ดึง employee/shift ไม่ได้ (ข้าม absent): ${e.message}`);
      await sendAdminAlert(
        'คำนวณคนขาดงานไม่ได้',
        `${e.message}\n\nรายงานวันนี้จะไม่มีตัวเลขขาดงาน — ดู logs\\run.log`
      );
    }

    // 4. format + ส่ง LINE
    const text = formatMessage(summary, target, leaveToday, absentInfo, leaveOk, { backfill: isBackfill });
    console.log('\n──── Message preview ────');
    console.log(text);
    console.log('─────────────────────────\n');

    if (DRY_RUN) {
      console.log('🟡 DRY_RUN=true → ไม่ส่ง LINE');
      return;
    }
    if (summary.total === 0 && (!absentInfo || absentInfo.expectedCount === 0)) {
      console.log('⚠️  ไม่มีข้อมูลสแกน + ไม่มีคนเข้างานวันนี้ → ไม่ส่ง LINE');
      return;
    }
    console.log('📤 ส่ง LINE...');
    await pushToLine({
      token: process.env.LINE_CHANNEL_TOKEN,
      groupId: process.env.LINE_GROUP_ID,
      text,
    });
    console.log('✅ ส่งสำเร็จ');
  } finally {
    if (extraBrowser) await extraBrowser.close().catch(() => {});
    await browser.close().catch(() => {});
  }
})().catch(async (e) => {
  console.error('❌ Error:', e.message);
  console.error(e.stack);

  if (e instanceof LoginFailedError || e.code === 'LOGIN_FAILED') {
    await sendAdminAlert(
      'Login legacyhr ไม่สำเร็จ',
      `Detail: ${e.message}\n\nวิธีแก้:\n1) เปิด .env เช็ค HMS_USER, HMS_PASS\n2) ลอง login มือเพื่อ verify`
    );
  } else if (e instanceof SessionExpiredError || e.code === 'SESSION_EXPIRED') {
    await sendAdminAlert('Session legacyhr หมดอายุระหว่างทำงาน', `ลองรัน npm start ซ้ำ`);
  } else {
    await sendAdminAlert('Script error', `รายงานวันนี้ไม่ส่ง:\n${e.message}\n\nดู logs\\run.log`);
  }
  await sendGroupFailNotice(target);
  process.exit(1);
});
