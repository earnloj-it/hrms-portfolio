// Parse raw leave rows from fetch-leave.js → structured records → filter ที่ active ในวันที่กำหนด
const dayjs = require('dayjs');

// Header: " 68018: สมหญิง ตัวอย่าง (เอ) / แผนก : Sales and marketing / ตำแหน่ง : Sales and marketing จำนวนเอกสาร 2 ฉบับ"
const HEADER_RE = /^\s*(\d{4,6})\s*:\s*(.+?)\s*\/\s*แผนก\s*:\s*(.+?)\s*\/\s*ตำแหน่ง\s*:\s*(.+?)(?:\s+จำนวนเอกสาร|\s*$)/;

// Detail: ' สมหญิง ตัวอย่าง (เอ) ยื่นขอ "ลาป่วยมีใบรับรองแพทย์" ขอลางาน ตั้งแต่วันที่ 06/01/2026 08:30 ถึงวันที่ 06/01/2026 17:30 หมายเหตุ : ลาป่วยวันที่ 6 ม.ค. 69 ... อนุมัติ...เอมอร สีลารักษ์'
const DETAIL_RE = /ยื่นขอ\s*["“](.+?)["”].*?ตั้งแต่วันที่\s*(\d{1,2}\/\d{1,2}\/\d{4})\s*(\d{1,2}:\d{2})?\s*ถึงวันที่\s*(\d{1,2}\/\d{1,2}\/\d{4})\s*(\d{1,2}:\d{2})?(?:\s*หมายเหตุ\s*:\s*(.*?))?(?:\s*อนุมัติ\.?\.?\.?(.*?))?$/;

function parseLeaveRows(rawPairs) {
  const records = [];
  for (const { header, detail } of rawPairs) {
    const hm = header.match(HEADER_RE);
    if (!hm) continue;
    const dm = detail.match(DETAIL_RE);
    if (!dm) {
      // header ตรงแต่ detail ไม่ตรง → log + skip
      records.push({
        empId: hm[1],
        fullName: hm[2].trim(),
        dept: hm[3].trim(),
        position: hm[4].trim(),
        leaveType: null,
        startDate: null,
        endDate: null,
        note: null,
        _rawDetail: detail,
        _parseError: true,
      });
      continue;
    }
    records.push({
      empId: hm[1],
      fullName: hm[2].trim(),
      dept: hm[3].trim(),
      position: hm[4].trim(),
      leaveType: dm[1].trim(),
      startDate: dm[2],
      startTime: dm[3] || null,
      endDate: dm[4],
      endTime: dm[5] || null,
      note: (dm[6] || '').trim() || null,
      approver: (dm[7] || '').trim().replace(/\s*\d{1,2}\/\d{1,2}\/\d{4}\s*$/, '') || null,
    });
  }
  return records;
}

/**
 * กรองเฉพาะคนที่ลา "active" ในวัน targetDate (start ≤ target ≤ end)
 */
function filterActiveOnDate(records, targetDate) {
  const target = dayjs(targetDate).startOf('day');
  return records.filter(r => {
    if (!r.startDate || !r.endDate) return false;
    const start = dayjs(r.startDate, 'DD/MM/YYYY').startOf('day');
    const end = dayjs(r.endDate, 'DD/MM/YYYY').endOf('day');
    return start.isValid() && end.isValid() &&
           (target.isSame(start, 'day') || target.isAfter(start, 'day')) &&
           (target.isSame(end, 'day') || target.isBefore(end, 'day'));
  });
}

module.exports = { parseLeaveRows, filterActiveOnDate };
