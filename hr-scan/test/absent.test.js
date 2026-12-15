// Standalone tests for computeAbsent — run: node test/absent.test.js
const assert = require('assert');
const dayjs = require('dayjs');
const { computeAbsent } = require('../src/absent');

let pass = 0;
function test(name, fn) {
  try { fn(); pass += 1; console.log(`  ✅ ${name}`); }
  catch (e) { console.error(`  ❌ ${name}\n     ${e.message}`); process.exitCode = 1; }
}

const emp = (id, dept = 'D1: ฝ่าย A') => ({ empId: id, fullName: `คน ${id}`, dept });
const employees = ['001', '002', '003', '004', '005'].map(id => emp(id));
const sat = dayjs('2026-06-20'); // เสาร์ (วันทำงาน)
const sun = dayjs('2026-06-21'); // อาทิตย์

console.log('computeAbsent:');

// 1) ปกติ: shiftsMap มี 'วันทำงาน' → นับ expected/absent ถูก
test('normal shifts → expected & absent computed', () => {
  const shifts = new Map([
    ['001', { status: 'วันทำงาน' }],
    ['002', { status: 'วันทำงาน' }],
    ['003', { status: 'วันทำงาน' }],
    ['004', { status: 'วันหยุดพนักงาน' }],
    ['005', { status: 'วันทำงาน' }],
  ]);
  const scans = [{ empId: '001' }, { empId: '002' }]; // 003,005 ขาด; 004 หยุด
  const r = computeAbsent({ employees, shiftsMap: shifts, scanRecords: scans, leaveToday: [], targetDate: sat });
  assert.strictEqual(r.fallbackUsed, null, 'ไม่ควร fallback');
  assert.strictEqual(r.expectedCount, 4);
  assert.strictEqual(r.offDayCount, 1);
  assert.deepStrictEqual(r.absent.map(a => a.empId).sort(), ['003', '005']);
});

// 2) บั๊กหลัก (เจอจริง 19-20 มิ.ย.): สถานะเป็นรหัสกะ WC001 ไม่ใช่ 'วันทำงาน' + มีคนสแกน → fall back
test('BUG CASE: status=shift-code (WC001) + scanners → fallback everyone-expected', () => {
  const shifts = new Map(employees.map(e => [e.empId, { status: 'WC001' }])); // legacyhr เปลี่ยนคอลัมน์
  const scans = [{ empId: '001' }, { empId: '002' }, { empId: '003' }]; // 3 คนมาสแกนจริง
  const r = computeAbsent({ employees, shiftsMap: shifts, scanRecords: scans, leaveToday: [], targetDate: sat });
  assert.strictEqual(r.fallbackUsed, 'shifts-status-mismatch');
  assert.strictEqual(r.expectedCount, 5, 'ทุกคน non-excluded = expected');
  assert.strictEqual(r.offDayCount, 0);
  assert.deepStrictEqual(r.absent.map(a => a.empId).sort(), ['004', '005'], '2 คนที่ไม่สแกน = ขาด');
});

// 3) สำคัญ: expected=0 แต่ "ไม่มีใครสแกนเลย" → ห้าม fallback (อาจเป็นวันหยุดจริง)
test('no working-status but NO scanners → do NOT fallback', () => {
  const shifts = new Map(employees.map(e => [e.empId, { status: 'WC001' }]));
  const r = computeAbsent({ employees, shiftsMap: shifts, scanRecords: [], leaveToday: [], targetDate: sat });
  assert.strictEqual(r.fallbackUsed, null, 'ไม่มีคนสแกน → ไม่ trigger sanity fallback');
  assert.strictEqual(r.expectedCount, 0);
  assert.strictEqual(r.absent.length, 0);
});

// 4) shiftsMap ว่างจริง (ดึงไม่ได้) วันทำงาน → no-shifts fallback (เดิม ไม่ regress)
test('empty shiftsMap (weekday) → no-shifts fallback', () => {
  const r = computeAbsent({ employees, shiftsMap: new Map(), scanRecords: [{ empId: '001' }], leaveToday: [], targetDate: sat });
  assert.strictEqual(r.fallbackUsed, 'no-shifts');
  assert.strictEqual(r.expectedCount, 5);
  assert.strictEqual(r.absent.length, 4);
});

// 5) วันอาทิตย์ + shiftsMap ว่าง → sunday-no-shifts (เดิม ไม่ regress)
test('empty shiftsMap (Sunday) → sunday heuristic', () => {
  const scans = [{ empId: '001' }];
  const r = computeAbsent({ employees, shiftsMap: new Map(), scanRecords: scans, leaveToday: [], targetDate: sun });
  assert.strictEqual(r.fallbackUsed, 'sunday-no-shifts');
  assert.strictEqual(r.expectedCount, 1, 'คนสแกน 1 คน = expected');
  assert.strictEqual(r.offDayCount, 4);
  assert.strictEqual(r.absent.length, 0, 'อาทิตย์ไม่ขึ้น absent');
});

// 6) วันอาทิตย์ + สถานะเป็นรหัสกะ + มีคนสแกน → sunday heuristic (ไม่ใช่ everyone-expected)
test('Sunday status-mismatch + scanners → sunday heuristic', () => {
  const shifts = new Map(employees.map(e => [e.empId, { status: 'WC001' }]));
  const scans = [{ empId: '002' }];
  const r = computeAbsent({ employees, shiftsMap: shifts, scanRecords: scans, leaveToday: [], targetDate: sun });
  assert.strictEqual(r.fallbackUsed, 'shifts-status-mismatch-sunday');
  assert.strictEqual(r.expectedCount, 1);
  assert.strictEqual(r.absent.length, 0);
});

// 7) exclude + leave ทำงานร่วมกับ fallback ถูกต้อง
test('fallback respects excludeIds and leave', () => {
  const shifts = new Map(employees.map(e => [e.empId, { status: 'WC001' }]));
  const scans = [{ empId: '001' }];
  const exclude = new Set(['005']); // ผู้บริหาร ไม่นับ
  const leave = [{ empId: '003' }];
  const r = computeAbsent({ employees, shiftsMap: shifts, scanRecords: scans, leaveToday: leave, excludeIds: exclude, targetDate: sat });
  assert.strictEqual(r.fallbackUsed, 'shifts-status-mismatch');
  assert.strictEqual(r.excludedCount, 1);
  assert.strictEqual(r.expectedCount, 4, '5 - 1 excluded');
  // ขาด = expected(001,002,003,004) - สแกน(001) - ลา(003) = 002,004
  assert.deepStrictEqual(r.absent.map(a => a.empId).sort(), ['002', '004']);
});

console.log(`\n${pass} tests passed`);
