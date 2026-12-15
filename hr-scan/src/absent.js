// Compute "ขาดงาน" = expected to work today - scanned - on leave
// expectedToday = active employees ที่ shift.status === "วันทำงาน"
// ยกเว้นคนใน excludeIds (เช่น ผู้บริหารที่ไม่สแกน) — ไม่นับ expected, ไม่ขึ้น absent
//
// Fallback rules (เพิ่ม 2026-05-25):
//   1) ถ้า targetDate เป็นวันอาทิตย์ → ทุกคน non-excluded = หยุดประจำ (ไม่สนใจ shiftsMap)
//      บริษัทใช้ Mon-Sat work week — Sunday off เป็น default
//   2) ถ้า shiftsMap ว่าง (legacyhr ดึงไม่สำเร็จ) → fall back เป็น "ทุกคน = expected"
//      เพื่อให้ absent calc ทำงานต่อได้ แทนที่จะแสดง 0/0/0 ผิดหมด
//   3) (เพิ่ม 2026-06-20) sanity check: ถ้า shiftsMap ดึงได้ แต่คำนวณ expected=0
//      ทั้งที่มีคนสแกนเข้างานจริง → สถานะกะที่อ่านได้ไม่มีค่าไหน = 'วันทำงาน' เลย
//      (เจอจริง 19-20 มิ.ย.: legacyhr เปลี่ยนคอลัมน์ → ช่อง status อ่านได้รหัสกะ WC001
//       แทน 'วันทำงาน'). expected=0 ทั้งที่มีคนสแกน = เป็นไปไม่ได้
//      → fall back เหมือนกรณี shiftsMap ว่าง (จนกว่าจะ re-map column ใน fetch-shifts)

/**
 * ทุกคน non-excluded = expected (ใช้ตอน shiftsMap ว่าง/เชื่อถือไม่ได้)
 * absent = expected ที่ไม่สแกน + ไม่ลา
 */
function computeEveryoneExpected({ employees, empById, scanRecords, leaveToday, excludeIds, fallbackUsed }) {
  const expected = new Set();
  let excludedCount = 0;
  for (const emp of employees) {
    if (excludeIds.has(emp.empId)) excludedCount += 1;
    else expected.add(emp.empId);
  }
  const scannedIds = new Set(scanRecords.map(r => r.empId));
  const leaveIds = new Set(leaveToday.map(l => l.empId));
  const absent = [];
  for (const empId of expected) {
    if (scannedIds.has(empId)) continue;
    if (leaveIds.has(empId)) continue;
    absent.push(empById.get(empId));
  }
  return {
    expectedCount: expected.size,
    totalActive: employees.length,
    offDayCount: 0,
    excludedCount,
    absent: absent.sort((a, b) => (a.dept || '').localeCompare(b.dept || '')),
    fallbackUsed,
  };
}

/**
 * Sunday heuristic: คนที่สแกน/ลา = expected, ที่เหลือ = หยุดประจำ, ไม่ขึ้น absent
 * ใช้ตอนหา expected ที่แท้จริงจาก shiftsMap ไม่ได้ (ว่าง/เชื่อถือไม่ได้) บนวันอาทิตย์
 */
function computeSundayHeuristic({ employees, scanRecords, leaveToday, excludeIds, fallbackUsed }) {
  const scannedIds = new Set(scanRecords.map(r => r.empId));
  const leaveIds = new Set(leaveToday.map(l => l.empId));
  let excludedCount = 0;
  let offDayCount = 0;
  const expected = new Set();
  for (const emp of employees) {
    if (excludeIds.has(emp.empId)) { excludedCount += 1; continue; }
    if (scannedIds.has(emp.empId) || leaveIds.has(emp.empId)) {
      expected.add(emp.empId);
    } else {
      offDayCount += 1;
    }
  }
  return {
    expectedCount: expected.size,
    totalActive: employees.length,
    offDayCount,
    excludedCount,
    absent: [],
    fallbackUsed,
  };
}

/**
 * @param employees   [{ empId, fullName, dept, type }] จาก fetch-employees
 * @param shiftsMap   Map<empId, { status, shift, ... }> จาก fetch-shifts
 * @param scanRecords [{ empId, fullName, dept, ... }] จาก parse.js
 * @param leaveToday  [{ empId, fullName, dept, ... }]
 * @param excludeIds  Set<string> empIds ที่ไม่ใช้สแกน (skip จาก expected + absent)
 * @param targetDate  dayjs — วันที่รายงาน (ใช้เช็ค Sunday fallback)
 * @returns { expectedCount, totalActive, offDayCount, excludedCount, absent, fallbackUsed }
 */
function computeAbsent({ employees, shiftsMap, scanRecords, leaveToday, excludeIds = new Set(), targetDate = null }) {
  const empById = new Map(employees.map(e => [e.empId, e]));
  const isSunday = targetDate && typeof targetDate.day === 'function' && targetDate.day() === 0;

  // ---- Sunday fallback: ใช้เฉพาะตอน shiftsMap ว่าง ----
  // ถ้าตารางกะใช้ได้ → ใช้ตามจริง (รองรับคนทำงานอาทิตย์)
  // ถ้าตารางกะว่าง + วันอาทิตย์ → heuristic จาก scan/leave
  if (isSunday && (!shiftsMap || shiftsMap.size === 0)) {
    return computeSundayHeuristic({ employees, scanRecords, leaveToday, excludeIds, fallbackUsed: 'sunday-no-shifts' });
  }

  // ---- shiftsMap ว่าง (วันอื่น): legacyhr ดึงไม่ได้ ----
  // fallback = ทุกคน non-excluded = expected (absent calc ทำงานต่อได้)
  if (!shiftsMap || shiftsMap.size === 0) {
    return computeEveryoneExpected({ employees, empById, scanRecords, leaveToday, excludeIds, fallbackUsed: 'no-shifts' });
  }

  // ---- ปกติ: ใช้ shiftsMap ----
  const expected = new Set();
  let offDayCount = 0;
  let excludedCount = 0;
  for (const emp of employees) {
    if (excludeIds.has(emp.empId)) {
      excludedCount += 1;
      continue;
    }
    const sh = shiftsMap.get(emp.empId);
    if (!sh) continue; // ไม่อยู่ในตารางกะ — skip
    if (sh.status === 'วันทำงาน') {
      expected.add(emp.empId);
    } else {
      offDayCount += 1;
    }
  }

  // ---- Sanity check: expected=0 ทั้งที่มีคนมาสแกน → สถานะกะเชื่อถือไม่ได้ ----
  // เป็นไปไม่ได้ที่ "ต้องเข้างาน 0 คน" แต่มีคนสแกนเข้างานจริง
  // (เจอจริง 19-20 มิ.ย.: legacyhr เปลี่ยนคอลัมน์ → status อ่านได้รหัสกะ WC001 แทน 'วันทำงาน')
  // → fall back เหมือน shiftsMap ว่าง (Mon-Sat assumption / Sunday heuristic)
  const activeScanners = scanRecords.filter(r => empById.has(r.empId) && !excludeIds.has(r.empId));
  if (expected.size === 0 && activeScanners.length > 0) {
    if (isSunday) {
      return computeSundayHeuristic({ employees, scanRecords, leaveToday, excludeIds, fallbackUsed: 'shifts-status-mismatch-sunday' });
    }
    return computeEveryoneExpected({ employees, empById, scanRecords, leaveToday, excludeIds, fallbackUsed: 'shifts-status-mismatch' });
  }

  const scannedIds = new Set(scanRecords.map(r => r.empId));
  const leaveIds = new Set(leaveToday.map(l => l.empId));

  // ขาด = expected - scanned - leave (exclude แล้วใน expected loop)
  const absent = [];
  for (const empId of expected) {
    if (scannedIds.has(empId)) continue;
    if (leaveIds.has(empId)) continue;
    const emp = empById.get(empId);
    absent.push(emp);
  }

  return {
    expectedCount: expected.size,
    totalActive: employees.length,
    offDayCount,
    excludedCount,
    absent: absent.sort((a, b) => (a.dept || '').localeCompare(b.dept || '')),
    fallbackUsed: null,
  };
}

module.exports = { computeAbsent };
