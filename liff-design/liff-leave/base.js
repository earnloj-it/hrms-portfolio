// ข้อมูลตัวอย่างของหน้าลา (ประเภท/สิทธิ/สาเหตุ ตามที่มีในระบบตอนนี้) — ใช้ร่วมกันทั้ง 3 แบบ
const TYPES = [
  { id: 1, name: 'ลากิจได้รับค่าจ้าง', left: 'เหลือ 7 วัน', why: 'K', sub: true },
  { id: 2, name: 'ลากิจไม่ได้รับค่าจ้าง', left: 'ไม่ได้รับค่าจ้าง', why: 'K', sub: true },
  { id: 10, name: 'ลากิจฉุกเฉิน', left: 'เหลือ 7 วัน', why: 'E' },
  { id: 12, name: 'ลากิจฉุกเฉินไม่ได้รับค่าจ้าง', left: 'เหลือ 7 วัน', why: 'E' },
  { id: 6, name: 'ลาพักร้อน', left: 'เหลือ 7 วัน', sub: true, noHour: true },
  { id: 3, name: 'ลาป่วยมีใบรับรองแพทย์', left: 'เหลือ 30 วัน', proof: true },
  { id: 11, name: 'ลาป่วยไม่มีใบรับรองแพทย์', left: 'เหลือ 30 วัน' },
  { id: 7, name: 'ลาป่วยไม่ได้รับค่าจ้าง', left: 'เหลือ 30 วัน' },
  { id: 20, name: 'ลาคลอด', left: 'เหลือ 120 วัน' },
];
const SELF = ['ตนเอง'], FAMILY = ['บิดา', 'มารดา', 'คู่สมรสหรือคู่ชีวิต', 'บุตร', 'พี่น้อง'];
const REASONS = {
  K: [['ติดต่อราชการ: บัตรประชาชน/งานทะเบียนบ้าน', SELF], ['ต่ออายุใบอนุญาตขับขี่ที่ขนส่ง', SELF], ['ทำหนังสือเดินทาง', SELF], ['จดทะเบียนสมรส', SELF],
      ['งานอุปสมบท', [...SELF, ...FAMILY]], ['งานศพบุคคลในครอบครัว', FAMILY], ['ทำธุรกรรมกับธนาคาร', SELF], ['มอบตัว/ปฐมนิเทศบุตรเข้าโรงเรียน', ['บุตร']]],
  E: [['รถเสีย ยางแตก ยางรั่ว', SELF], ['กระเป๋าสตางค์หรือเอกสารสูญหาย', SELF], ['ฝนตกหนัก น้ำท่วม', SELF], ['อุบัติเหตุรถเฉี่ยวชน', SELF],
      ['บุตรป่วยกะทันหัน', ['บุตร']], ['บุคคลในครอบครัวประสบอุบัติเหตุหรือเสียชีวิต', FAMILY]],
};
const TEAM = ['นางสาววิไล ทองดี', 'นายอนันต์ ศรีสุข', 'นายชัยวัฒน์ มีสุข'];

const $ = (s, el = document) => el.querySelector(s);
const typeOf = (id) => TYPES.find((t) => t.id == id);
/** เติม <select> ใหม่ทั้งชุด; เหลือตัวเลือกเดียวเลือกให้เลย */
function fill(select, items, blank, value) {
  select.replaceChildren(...(blank ? [new Option(blank, '')] : []), ...items.map(([text, v]) => new Option(text, v ?? text)));
  select.value = items.some(([t, v]) => (v ?? t) == value) ? value : items.length === 1 ? (items[0][1] ?? items[0][0]) : '';
}
const PARTS = { full: 'เต็มวัน', am: 'ครึ่งเช้า', pm: 'ครึ่งบ่าย', hour: 'รายชั่วโมง' };
const thaiDate = (v) => v ? new Date(v + 'T00:00').toLocaleDateString('th-TH', { weekday: 'short', day: 'numeric', month: 'short' }) : '–';
/** ตัวเลขสรุปของตัวอย่าง: นับทุกวันในช่วง (ระบบจริงนับเฉพาะวันทำงานจากฝั่งเซิร์ฟเวอร์) */
function figures(s) {
  const days = s.part === 'full' ? Math.max(1, Math.round((new Date(s.end) - new Date(s.start)) / 864e5) + 1) : s.part === 'hour' ? s.hours / 8 : 0.5;
  const left = parseFloat(typeOf(s.type).left.replace(/\D+/g, '')) || null;
  return { days, after: left === null ? null : left - days, year: 4 + days };
}
const num = (n) => `${+n.toFixed(2)} วัน`;
const typeItems = () => TYPES.map((t) => [`${t.name} · ${t.left}`, t.id]);
