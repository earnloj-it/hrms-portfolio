// Format summary → Thai LINE message
const dayjs = require('dayjs');

function thaiDate(d) {
  return `${d.format('DD/MM')}/${d.year() + 543}`;
}

function shortName(fullName) {
  const m = fullName.match(/\(([^)]+)\)/);
  if (m) return m[1].trim();
  return fullName.split(/\s+/)[0] || fullName;
}

function shortLeaveType(t) {
  if (!t) return 'ลา';
  return t
    .replace(/ลาป่วยมีใบรับรองแพทย์/, 'ลาป่วย+ใบ')
    .replace(/ลาป่วยไม่มีใบรับรองแพทย์/, 'ลาป่วย')
    .replace(/ลาพักร้อน/, 'พักร้อน')
    .replace(/ลากิจ.*/, 'ลากิจ');
}

const THAI_DOW = ['อาทิตย์', 'จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์'];

/**
 * @param summary      { total, onTimeCount, lateCount, late, byDept } จาก parse.js
 * @param reportDate   dayjs
 * @param leaveToday   [{fullName, dept, leaveType, startDate, endDate, ...}]
 * @param absentInfo   { expectedCount, totalActive, offDayCount, absent: [{empId, fullName, dept}] }
 *                     ถ้า null/undefined → ไม่แสดง section absent (fallback ถ้าดึง shift/master ไม่ได้)
 * @param leaveOk      true = ดึงข้อมูลลาสำเร็จ, false = ดึงไม่ได้ (โชว์ N/A แทน 0 กันเข้าใจผิด)
 */
function formatMessage(summary, reportDate, leaveToday = [], absentInfo = null, leaveOk = true, { backfill = false } = {}) {
  const d = dayjs(reportDate);
  const dow = THAI_DOW[d.day()];
  const lines = [];
  lines.push(`📊 รายงานสแกนนิ้ว ${thaiDate(d)} (${dow})`);
  lines.push('');

  if (absentInfo && absentInfo.totalActive != null) {
    lines.push(`👥 จำนวนพนักงานทั้งหมด ${absentInfo.totalActive} คน  เข้างาน ${absentInfo.expectedCount} คน (หยุดประจำ ${absentInfo.offDayCount} คน)`);
  } else {
    lines.push(`👥 เข้างาน ${summary.total} คน (${summary.byDept.length} แผนก)`);
  }

  const absentCount = absentInfo?.absent?.length ?? 0;
  const leaveStr = leaveOk ? `${leaveToday.length}` : 'N/A';
  lines.push(`✅ มา: ${summary.total}   ⏰ สาย: ${summary.lateCount}   🌴 ลา: ${leaveStr}${absentInfo ? `   ❌ ขาด: ${absentCount}` : ''}`);

  // เตือนถ้าดึงข้อมูลบางส่วนไม่ได้ — กัน HR เข้าใจผิดว่าตัวเลขครบ
  const missing = [];
  if (!leaveOk) missing.push('ลา');
  if (!absentInfo) missing.push('ขาดงาน');
  if (missing.length) {
    lines.push(`⚠️ ดึงข้อมูล ${missing.join(' + ')} ไม่ได้ — ตัวเลขอาจไม่ครบ`);
  }
  lines.push('');

  // คนสาย
  if (summary.late.length > 0) {
    lines.push('⏰ สาย:');
    for (const p of summary.late) {
      lines.push(`  • ${p.fullName} — ${p.timeStr}`);
    }
    lines.push('');
  }

  // คนลาวันนี้
  if (leaveToday.length > 0) {
    lines.push('🌴 ลาวันนี้:');
    const byDeptL = new Map();
    for (const l of leaveToday) {
      const key = l.dept || '(ไม่ระบุแผนก)';
      if (!byDeptL.has(key)) byDeptL.set(key, []);
      byDeptL.get(key).push(l);
    }
    for (const [dept, list] of byDeptL.entries()) {
      lines.push(`  ▸ ${dept}`);
      for (const l of list) {
        const range = l.startDate === l.endDate ? '' : ` (${l.startDate}–${l.endDate})`;
        lines.push(`     • ${l.fullName} — ${shortLeaveType(l.leaveType)}${range}`);
      }
    }
    lines.push('');
  }

  // คนขาด
  if (absentInfo && absentInfo.absent && absentInfo.absent.length > 0) {
    lines.push('❌ ขาดงาน (ไม่ scan, ไม่ลา):');
    const byDeptA = new Map();
    for (const a of absentInfo.absent) {
      const key = a.dept || '(ไม่ระบุแผนก)';
      if (!byDeptA.has(key)) byDeptA.set(key, []);
      byDeptA.get(key).push(a);
    }
    for (const [dept, list] of byDeptA.entries()) {
      lines.push(`  ▸ ${dept}`);
      for (const p of list) {
        lines.push(`     • ${p.fullName} (${p.empId})`);
      }
    }
    lines.push('');
  }

  // รายละเอียดตามแผนก (รายชื่อคนเข้างาน)
  lines.push('📍 รายละเอียดตามแผนก');
  for (const { dept, list } of summary.byDept) {
    lines.push('');
    lines.push(`▸ ${dept} (${list.length} คน)`);
    const chunks = list.map(p => `${p.timeStr} ${shortName(p.fullName)}`);
    for (let i = 0; i < chunks.length; i += 3) {
      lines.push('  ' + chunks.slice(i, i + 3).join('  • '));
    }
  }

  lines.push('');
  lines.push(backfill
    ? '— ส่งย้อนหลัง (ระบบขัดข้อง) ข้อมูลสแกนทั้งวัน'
    : '— อัปเดตอัตโนมัติ ทุก 09:15 น.');

  let msg = lines.join('\n');
  if (msg.length > 4900) {
    msg = msg.slice(0, 4800) + '\n\n…(ตัดเพราะข้อความยาวเกิน)';
  }
  return msg;
}

module.exports = { formatMessage };
