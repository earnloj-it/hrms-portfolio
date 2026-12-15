// ดึงข้อมูลแต่ละส่วนจาก LegacyHR แล้วแปลงเป็นรูปที่ ACME-HRMS รับ (app/Legacyhr/Importer.php)
// ส่วนแปลง (parse*) เป็นฟังก์ชันล้วน ทดสอบได้ใน test/acmehrms.test.js
const { connect, search } = require('./hms');

const num = (v) => (v === null || v === undefined || v === '' || Number.isNaN(Number(v)) ? 0 : Number(v));
const isoDate = (dmy) => { const [d, m, y] = dmy.split('/').map(Number); return `${y > 2400 ? y - 543 : y}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`; };

// ---------- พนักงาน ----------
function parseEmployees(payload) {
  const out = new Map();
  const walk = (node, dept) => {
    if (!node || typeof node !== 'object') return;
    const code = String(node.code || '');
    if (/^D\d+$/.test(code)) dept = `${code}: ${String(node.name || '').trim()}`;
    const id = String(node.employee_code || '').trim();
    if (id) {
      out.set(id, {
        code: id,
        name: [node.employee_name, node.employee_last_name].map((s) => String(s || '').trim()).filter(Boolean).join(' '),
        nickname: String(node.employee_nickname || '').trim(),
        dept: dept || null,
        type: node.employee_type_code_name || node.employee_type_group_name || null,
        position: node.position_name || null,
        active: node.sys_del_flag !== 'Y' && node.emp_sys_del_flag !== 'Y' && node.signout_flag !== 'Y',
      });
    }
    for (const c of node.child || []) walk(c, dept);
  };
  for (const n of payload || []) walk(n, null);
  return [...out.values()];
}
async function employees(ctx) {
  const call = await connect(ctx, { path: '/organization/organization-employee', action: 'get_list_employee_in_orgchart' });
  return parseEmployees((await call({ sys_del_flag: 'A' })).payload);
}

// ---------- วันหยุดบริษัท ----------
function parseHolidays(payload, year) {
  const months = Array.isArray(payload) ? payload : [];
  return months.flatMap((m) => (m.holiday_list || [])
    // เฉพาะวันหยุดของทั้งบริษัท (ไม่จำกัดสาขา/แผนก/คน)
    .filter((h) => !(h.organization || []).length || h.organization.some((o) => !o.branch_id && !o.department_id && !o.division_id && !o.section_id && !o.position_id && !o.employee_id))
    .map((h) => ({ date: `${year}-${m.month_code}-${String(h.date).padStart(2, '0')}`, name: String(h.name || 'วันหยุด').trim() })));
}
async function holidays(ctx, year) {
  const call = await connect(ctx, { path: '/setting/setting-holiday', action: 'get_company_holiday_in_year' });
  return parseHolidays((await call({ year })).payload, year);
}

// ---------- วันทำงาน/วันหยุดรายคน (ทั้งเดือน) ----------
function parseSchedule(payload) {
  return (payload?.child || []).map((c) => ({
    code: String(c.profile?.employee_code || '').trim(),
    days: Object.fromEntries(Object.entries(c.daily || {}).filter(([, v]) => v?.holiday_flag_lv).map(([date, v]) => [date, `${v.holiday_flag_lv}:${v.work_cycle_code || ''}`])),
  })).filter((r) => r.code && Object.keys(r.days).length);
}
async function schedule(ctx, months) {
  const call = await connect(ctx, {
    path: '/salary/time/time-improve',
    action: 'get_work_cycle_holiday_multiple',
    act: async (page) => {
      const tab = page.locator('.mat-tab-label, .mat-mdc-tab, [role=tab]').filter({ hasText: 'จัดการกะการทำงาน-วันหยุด' }).first();
      await tab.waitFor({ state: 'visible', timeout: 30000 });
      await page.waitForTimeout(1500);
      await tab.click();
      await page.waitForTimeout(2000);
      await search(page);
    },
  });
  const out = [];
  for (const month of months) out.push({ month, rows: parseSchedule((await call({ month_no: month })).payload) });
  return out;
}

// ---------- การสแกน ----------
function parseScans(payload) {
  const coord = (v, max) => { const n = Number(v); return v !== null && v !== '' && Number.isFinite(n) && n !== 0 && Math.abs(n) <= max ? n : null; };
  return (payload || []).flatMap((b) => (b.child || []).flatMap((d) => d.child || []))
    .filter((r) => r.sys_del_flag !== 'Y' && r.attendance_datetime)
    .map((r) => ({
      pin: String(r.fing_code || r.employee_code || '').trim(),
      at: String(r.attendance_datetime).slice(0, 19),
      device: String(r.device_name || '').trim(),
      lat: coord(r.latitude, 90),
      lng: coord(r.longitude, 180),
    }))
    .filter((r) => r.pin);
}
async function scans(ctx, from, to) {
  const call = await connect(ctx, {
    path: '/report/report-time-approve',
    action: 'export_time_attendance',
    act: async (page) => { await page.waitForTimeout(3000); await search(page); },
  });
  const size = 3000;
  const rows = [];
  for (let pageNo = 1; pageNo <= 50; pageNo++) {
    const json = await call({ type: 'json', date_from: from, date_to: to, _PAGE: pageNo, _NUMBER_PER_PAGE: size });
    const part = parseScans(json.payload);
    rows.push(...part);
    const total = Number(json._PAGINATION?._TOTAL_RECORDS || 0);
    if (pageNo * size >= total || !part.length) {
      // ตรวจว่าได้ครบและอยู่ในช่วงที่ขอ (กันหน้าเว็บเปลี่ยนแล้วส่งวันผิด)
      const wrong = rows.find((r) => r.at.slice(0, 10) < from || r.at.slice(0, 10) > to);
      if (wrong) throw new Error(`สแกนผิดช่วงวันที่: ขอ ${from}–${to} ได้ ${wrong.at.slice(0, 10)}`);
      return rows;
    }
  }
  throw new Error('สแกนมากผิดปกติ (เกิน 50 หน้า)');
}

// ---------- ใบลาทั้งปี ----------
const RANGE_RE = /ตั้งแต่วันที่\s*(\d{1,2}\/\d{1,2}\/\d{4})\s*(\d{1,2}:\d{2})?\s*ถึงวันที่\s*(\d{1,2}\/\d{1,2}\/\d{4})\s*(\d{1,2}:\d{2})?/;
function parseLeaves(payload) {
  const rows = [];
  const bad = [];
  for (const person of payload || []) {
    for (const doc of person.docs?.time_leave || []) {
      const type = /["“](.+?)["”]/.exec(doc.header || '')?.[1]?.trim();
      const m = RANGE_RE.exec(doc.detail || '');
      if (!type || !m) { bad.push(doc.doc_id); continue; }
      const note = /หมายเหตุ\s*:\s*([\s\S]*?)(?:\n|$)/.exec(doc.detail)?.[1]?.trim() || '';
      const time = (t) => (t ? t.padStart(5, '0') : null);
      rows.push({
        doc: String(doc.doc_id), code: String(person.profile?.employee_code || '').trim(), type,
        start: isoDate(m[1]), start_time: time(m[2]), end: isoDate(m[3]), end_time: time(m[4]),
        status: String(doc.approve_flag || ''), note: note.slice(0, 250),
      });
    }
  }
  return { rows, bad };
}
/** รายงานรายละเอียดโควตา: แถวหัว "รหัส: ชื่อ แผนก: …" ตามด้วยแถวรายวัน ลำดับ|วันที่|ปี|ประเภท|ช่องทาง|วัน|หมายเหตุ */
function parseLeaveDays(payload) {
  const rows = [];
  let code = null;
  for (const raw of payload?.row || []) {
    const r = (Array.isArray(raw) ? raw : []).map((c) => String(c?.data ?? '').trim());
    const head = /^(\S+?):\s/.exec(r[0] || '');
    if (head && r.length < 5) { code = head[1]; continue; }
    if (!code || !/^\d{1,2}\/\d{1,2}\/\d{4}$/.test(r[1] || '')) continue;
    rows.push({ code, date: isoDate(r[1]), type: r[3], days: num(r[5]), note: (r[6] || '').slice(0, 250) });
  }
  return rows;
}
const LEAVE_FLAGS = ['01', '02', '03', '06', '07', '10', '11', '12', '09'];
async function leaves(ctx, year) {
  const call = await connect(ctx, { path: '/salary/documents/time-leave', action: 'get_time_leave_search' });
  // sys_del_flag A = รวมคนที่ลาออกแล้ว (ไม่งั้นใบลาของคนลาออกจะดูเหมือนถูกยกเลิก)
  const { rows: docs, bad } = parseLeaves((await call({ year: String(year), month: '', from_dt: '', to_dt: '', approve_flag: '', sys_del_flag: 'A' })).payload);
  if (bad.length) throw new Error(`อ่านใบลาไม่ออก ${bad.length} ใบ — รูปแบบ LegacyHR เปลี่ยน`);

  // รายงานโควตาใช้ช่องทางเดียวกับรายงานผลการคำนวณเวลา เปลี่ยนเฉพาะชื่อรายงาน
  const report = await connect(ctx, { path: '/report/report-time', action: 'sumtime_month', act: async (page) => { await page.waitForTimeout(6000); await search(page); } });
  const days = parseLeaveDays((await report({
    _action: 'quota_detail', type: 'json', date_from: undefined, date_to: undefined, from_dt: `${year}-01-01`, to_dt: `${year}-12-31`,
    employee_lists: [], time_leave_flag: LEAVE_FLAGS, time_leave_source: ['Manual', 'Calculation', 'Simulate', 'Import'], sys_del_flag: 'A', _recordperpage: 1000, _pageno: 1,
  })).payload);
  if (days.length < 20) throw new Error(`รายงานวันลามีแค่ ${days.length} แถว — ผิดปกติ`);
  return { days, docs };
}

// ---------- ยอดสาย/ขาดของรอบ ----------
function parseCycle(payload) {
  const starts = {};
  let index = 0;
  for (const cell of payload?.column?.[0] || []) { starts[String(cell.data).replace(/\s+/g, '')] = index; index += Number(cell.colspan) || 1; }
  const col = { work: starts['วันทำงาน'], present: starts['มาทำงาน'], late: starts['สาย'], absent: starts['ขาดงาน'] };
  if (Object.values(col).some((v) => v === undefined)) throw new Error('ตารางผลคำนวณเวลาเปลี่ยนรูปแบบ');
  return (payload.row || []).map((r) => r.map((c) => c.data)).filter((r) => r.length >= index && /^[0-9A-Za-z-]{3,20}$/.test(String(r[0] || '').trim()))
    .map((r) => ({
      code: String(r[0]).trim(), work_days: num(r[col.work]), present_days: num(r[col.present]),
      late_count: num(r[col.late]), late_minutes: num(r[col.late + 1]), absent_days: num(r[col.absent]),
    }));
}
async function cycle(ctx, from, to) {
  const call = await connect(ctx, {
    path: '/report/report-time',
    action: 'sumtime_month',
    act: async (page) => { await page.waitForTimeout(6000); await search(page); },
  });
  return parseCycle((await call({ type: 'json', date_from: from, date_to: to })).payload);
}

module.exports = { employees, holidays, schedule, scans, leaves, cycle, parseEmployees, parseHolidays, parseSchedule, parseScans, parseLeaves, parseLeaveDays, parseCycle };
