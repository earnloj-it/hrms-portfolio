// Standalone tests for the ACME-HRMS bridge parsers — run: node test/acmehrms.test.js
const assert = require('assert');
const c = require('../src/acmehrms/collect');

let pass = 0;
function test(name, fn) { try { fn(); pass += 1; console.log(`  ✅ ${name}`); } catch (e) { console.error(`  ❌ ${name}\n     ${e.message}`); process.exitCode = 1; } }
console.log('acmehrms:');

test('employees: department inherited, signed-out = inactive', () => {
  const rows = c.parseEmployees([{ code: 'X', child: [{ code: 'D003', name: 'ต้นทุน', child: [
    { employee_code: '60001', employee_name: 'ก', employee_last_name: 'ข', employee_nickname: 'ค', sys_del_flag: 'N', emp_sys_del_flag: 'N', signout_flag: 'N' },
    { employee_code: '60002', employee_name: 'ง', sys_del_flag: 'N', signout_flag: 'Y' }] }] }]);
  assert.deepStrictEqual(rows.map((r) => [r.code, r.name, r.dept, r.active]), [['60001', 'ก ข', 'D003: ต้นทุน', true], ['60002', 'ง', 'D003: ต้นทุน', false]]);
});
test('schedule: flag and shift per day', () => {
  const rows = c.parseSchedule({ child: [{ profile: { employee_code: '60001' }, daily: { '2026-12-05': { holiday_flag_lv: '01', work_cycle_code: 'WC001' }, '2026-12-06': { holiday_flag_lv: '', work_cycle_code: 'WC001' } } }] });
  assert.deepStrictEqual(rows, [{ code: '60001', days: { '2026-12-05': '01:WC001' } }]);
});
test('scans: flattened, deleted dropped, bad coordinates null', () => {
  const rows = c.parseScans([{ child: [{ child: [
    { fing_code: '60001', attendance_datetime: '2026-11-30 07:55:00', device_name: 'office', latitude: '16.8', longitude: '100.2', sys_del_flag: 'N' },
    { employee_code: '60002', attendance_datetime: '2026-11-30 08:00:00', device_name: null, latitude: '', longitude: null, sys_del_flag: 'N' },
    { employee_code: '60003', attendance_datetime: '2026-11-30 08:00:00', sys_del_flag: 'Y' }] }] }]);
  assert.deepStrictEqual(rows, [{ pin: '60001', at: '2026-11-30 07:55:00', device: 'office', lat: 16.8, lng: 100.2 }, { pin: '60002', at: '2026-11-30 08:00:00', device: '', lat: null, lng: null }]);
});
test('leaves: type, range, times, note, status', () => {
  const { rows, bad } = c.parseLeaves([{ profile: { employee_code: '60001' }, docs: { time_leave: [
    { doc_id: 'A1', header: 'ก ข (ค) ยื่นขอ "ลาพักร้อน"', detail: 'ขอลางาน ตั้งแต่วันที่ 06/01/2026 08:00 ถึงวันที่ 07/01/2026 17:00\nหมายเหตุ : กลับบ้าน\n', approve_flag: '02' },
    { doc_id: 'A2', header: 'แปลก', detail: 'x', approve_flag: '02' }] } }]);
  assert.deepStrictEqual(rows, [{ doc: 'A1', code: '60001', type: 'ลาพักร้อน', start: '2026-01-06', start_time: '08:00', end: '2026-01-07', end_time: '17:00', status: '02', note: 'กลับบ้าน' }]);
  assert.deepStrictEqual(bad, ['A2']);
});
test('leave days: grouped by employee header', () => {
  const r = (...a) => a.map((data) => ({ data }));
  const rows = c.parseLeaveDays({ row: [r('61001: ก ข (ค) แผนก: ฝ่าย'), r('1', '15/01/2026', '2026', 'ลากิจฉุกเฉิน (ใช้…)', 'Calculation', '0.1250', 'ธุระ'), r('รวม', '', '', '', '', '1', ''), r('61002: ง แผนก: ฝ่าย'), r('1', '16/01/2026', '2026', 'ลาพักร้อน', 'Manual', '1.0000', '')] });
  assert.deepStrictEqual(rows, [{ code: '61001', date: '2026-01-15', type: 'ลากิจฉุกเฉิน (ใช้…)', days: 0.125, note: 'ธุระ' }, { code: '61002', date: '2026-01-16', type: 'ลาพักร้อน', days: 1, note: '' }]);
});
test('cycle: columns found by header, group rows skipped', () => {
  const cell = (data, colspan = 1) => ({ data, colspan });
  const rows = c.parseCycle({
    column: [[cell('ลำดับ'), cell('ชื่อ-นามสกุล'), cell('วันทำงาน'), cell('มาทำงาน', 2), cell('สาย', 2), cell('ขาดงาน', 2)], []],
    row: [[cell('แผนก', 2), cell(''), cell(''), cell(''), cell(''), cell(''), cell('')], ['60001', 'ก', '26', '24', '184:00:00', '2', '17', '0.50', '04:00'].map((d) => cell(d))],
  });
  assert.deepStrictEqual(rows, [{ code: '60001', work_days: 26, present_days: 24, late_count: 2, late_minutes: 17, absent_days: 0.5 }]);
  assert.throws(() => c.parseCycle({ column: [[cell('x')]], row: [] }), /เปลี่ยนรูปแบบ/);
});
test('holidays: company-wide only', () => {
  const rows = c.parseHolidays([{ month_code: '04', holiday_list: [{ date: '13', name: 'สงกรานต์', organization: [{ company_id: 'x' }] }, { date: '15', name: 'ทั้งบริษัท', organization: [] }, { date: '14', name: 'เฉพาะแผนก', organization: [{ company_id: 'x', department_id: 'd' }] }] }], 2026);
  assert.deepStrictEqual(rows, [{ date: '2026-04-13', name: 'สงกรานต์' }, { date: '2026-04-15', name: 'ทั้งบริษัท' }]);
});
console.log(`\n${pass} tests passed`);
