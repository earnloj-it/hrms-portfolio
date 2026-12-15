// Parse legacyhr attendance Excel → JSON
// Sheet "000000": title | header | (section: สำนักงาน/แผนก) | data rows...
// Data row: ลำดับ | รหัสพนักงาน | รหัสลายนิ้วมือ | ชื่อ-นามสกุล | ตำแหน่ง | วิธีการ | ลงเวลา | ชื่อสถานที่ | สถานที่ | ชื่ออุปกรณ์ | รายละเอียดการลงเวลา
const XLSX = require('xlsx');
const dayjs = require('dayjs');

function parseAttendance(xlsxPath) {
  const wb = XLSX.readFile(xlsxPath, { cellDates: false });
  const sheetName = wb.SheetNames[0]; // "000000" หรือชื่ออื่นถ้า legacyhr เปลี่ยน
  const ws = wb.Sheets[sheetName];
  const rows = XLSX.utils.sheet_to_json(ws, { header: 1, defval: '' });

  // หา header row (มีคำว่า "รหัสพนักงาน")
  let headerIdx = rows.findIndex(r => r.some(c => String(c).includes('รหัสพนักงาน')));
  if (headerIdx === -1) throw new Error('หา header row ไม่เจอ — legacyhr อาจเปลี่ยนรูปแบบ');

  let currentBranch = '';
  let currentDept = '';
  const records = [];

  for (let i = headerIdx + 1; i < rows.length; i++) {
    const r = rows[i] || [];
    const first = String(r[0] || '').trim();

    // section header
    if (first.startsWith('สำนักงานสาขา') || first.startsWith('สำนักงาน/สาขา')) {
      currentBranch = first.split(':').slice(1).join(':').trim();
      continue;
    }
    if (first.startsWith('แผนก')) {
      currentDept = first.split(':').slice(1).join(':').trim();
      continue;
    }

    // data row: ลำดับเป็นตัวเลข
    if (!/^\d+$/.test(first)) continue;

    const empId = String(r[1] || '').trim();
    const fingerprintId = String(r[2] || '').trim();
    const fullName = String(r[3] || '').trim();
    const position = String(r[4] || '').trim();
    const method = String(r[5] || '').trim();
    const timestampStr = String(r[6] || '').trim();
    const locationName = String(r[7] || '').trim();
    const deviceName = String(r[9] || '').trim();

    if (!empId || !timestampStr) continue;

    // parse timestamp "DD/MM/YYYY HH:MM:SS"
    const t = dayjs(timestampStr, 'DD/MM/YYYY HH:mm:ss');

    records.push({
      branch: currentBranch,
      dept: currentDept,
      empId,
      fingerprintId,
      fullName,
      position,
      method,
      timestamp: t.isValid() ? t.toISOString() : null,
      timeStr: t.isValid() ? t.format('HH:mm') : timestampStr,
      locationName,
      deviceName,
    });
  }

  return { sheetName, records };
}

function toMinutes(hhmm) {
  const [h, m] = hhmm.split(':').map(Number);
  return h * 60 + m;
}

/**
 * Group records by employee, keep earliest clock-in per person
 * @param {object} parsed
 * @param {string} lateCutoff - "HH:MM"
 * @param {object} specialCutoffs - { empId: "HH:MM" } กรณีพิเศษเข้างานไม่ตรงเวลาปกติ
 */
function summarize(parsed, lateCutoff = '08:00', specialCutoffs = {}) {
  const cutoffMinutes = toMinutes(lateCutoff);

  // group by empId → keep earliest
  const earliest = new Map();
  for (const rec of parsed.records) {
    const prev = earliest.get(rec.empId);
    if (!prev || (rec.timestamp && rec.timestamp < prev.timestamp)) {
      earliest.set(rec.empId, rec);
    }
  }

  const people = [...earliest.values()];
  const onTime = [];
  const late = [];

  for (const p of people) {
    if (!p.timestamp) { onTime.push(p); continue; }
    const d = dayjs(p.timestamp);
    const m = d.hour() * 60 + d.minute();
    const personCutoff = specialCutoffs[p.empId] ? toMinutes(specialCutoffs[p.empId]) : cutoffMinutes;
    if (m > personCutoff) late.push(p);
    else onTime.push(p);
  }

  // group ตามแผนก
  const byDept = new Map();
  for (const p of people) {
    const key = p.dept || '(ไม่ระบุแผนก)';
    if (!byDept.has(key)) byDept.set(key, []);
    byDept.get(key).push(p);
  }
  // sort each dept by time
  for (const list of byDept.values()) {
    list.sort((a, b) => (a.timestamp || '').localeCompare(b.timestamp || ''));
  }

  return {
    total: people.length,
    onTimeCount: onTime.length,
    lateCount: late.length,
    late: late.sort((a, b) => (a.timestamp || '').localeCompare(b.timestamp || '')),
    byDept: [...byDept.entries()].map(([dept, list]) => ({ dept, list })),
  };
}

module.exports = { parseAttendance, summarize };
