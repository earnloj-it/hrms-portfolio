# แบบเสนอ (ยังไม่มีในโค้ด): หน้าอนุมัติแยกแท็บ ใบลา / OT / ใบบันทึกเวลา + ปุ่มอนุมัติ OT ทั้งหมด + กล่องยืนยัน
# วิธี: เปิดหน้าอนุมัติจริงในเครื่องตัวอย่าง แล้วจัดหน้าใหม่ด้วย CSS ชุดเดิมก่อนเก็บโครง  ·  ใช้: python mock_approve.py <base-url> <outdir>
import json, sys
from playwright.sync_api import sync_playwright
from capture import EXTRACT

BASE, OUT = sys.argv[1].rstrip('/'), sys.argv[2]
RESHAPE = r'''(state) => {
  const main = document.querySelector('main');
  const cards = [...main.querySelectorAll('section')].filter((s) => s.querySelector('form'));
  const isOt = (s) => s.querySelector('h2').textContent.includes('OT');
  const ot = cards.find(isOt), leave = cards.find((s) => !isOt(s));
  // OT ตัวอย่างอีก 2 ใบ ให้เห็นปุ่มอนุมัติทั้งหมดกับหลายรายการ
  const more = [['นายกมล บุญเรือง', '17:00–20:00 (3 ชม.)', 'เทคอนกรีตพื้นชั้น 3'], ['นางสาววิไล ทองดี', '17:00–18:30 (1.5 ชม.)', 'ตรวจรับวัสดุรอบเย็น']];
  const ots = [ot, ...more.map(([name, time, work]) => {
    const c = ot.cloneNode(true), b = c.querySelectorAll('.row b');
    b[0].textContent = name; b[b.length - 1].textContent = time; c.querySelector('p.muted').textContent = 'งานที่ทำ: ' + work;
    ot.after(c); return c;
  })];
  const counts = { leave: cards.filter((s) => !isOt(s)).length, ot: ots.length };
  const tab = state === 'leave' ? 'leave' : 'ot';
  main.insertAdjacentHTML('afterbegin', `<nav class="tabs" aria-label="ประเภทคำขอ">
    <a ${tab === 'leave' ? 'aria-current="page"' : ''}>ใบลา · ${counts.leave}</a>
    <a ${tab === 'ot' ? 'aria-current="page"' : ''}>OT · ${counts.ot}</a>
    <a>ใบบันทึกเวลา · 0</a></nav>`);
  cards.concat(ots).forEach((s) => { if (isOt(s) !== (tab === 'ot')) s.remove(); });
  const emergency = main.querySelector('a.btn.ghost');
  if (tab === 'leave') emergency?.remove();
  else {
    main.querySelector('.tabs').insertAdjacentHTML('afterend', `<section>
      <button class="ok" style="margin-top:0">อนุมัติ OT ทั้งหมด ${counts.ot} รายการ</button>
      <p class="muted" style="margin-top:10px">รายการที่ไม่อนุมัติ ให้กดไม่อนุมัติในการ์ดของรายการนั้นก่อน</p></section>`);
  }
  if (state === 'confirm') {
    const rows = ots.map((s) => { const b = s.querySelectorAll('.row b'); return `<div class="row"><span>${b[0].textContent}</span><b>${b[b.length - 1].textContent}</b></div>`; }).join('');
    document.documentElement.style.cssText = 'height:812px;overflow:hidden'; document.body.style.cssText += ';height:812px;overflow:hidden';
    document.body.insertAdjacentHTML('beforeend', `<div class="scrim" style="position:fixed;inset:0;background:rgba(31,29,30,.5)"></div>
      <section class="sheet" role="dialog" aria-label="ยืนยันอนุมัติทั้งหมด" style="position:fixed;left:0;right:0;bottom:0;margin:0 auto;max-width:34rem;padding:20px 16px 28px;border-radius:24px 24px 0 0;border:0;box-shadow:0 -12px 30px -12px rgba(31,29,30,.35)">
        <h2 style="font-size:1.1rem">อนุมัติ OT ทั้งหมด ${counts.ot} รายการ?</h2>
        <p class="muted" style="margin-bottom:12px">วันจันทร์ 14 ธ.ค. · รวม 6.5 ชั่วโมง</p>
        ${rows}
        <div class="acts"><button class="ghost">ยกเลิก</button><button class="ok">ยืนยันอนุมัติ</button></div>
      </section>`);
  }
}'''
STATES = [('approve-tab-leave', 'แบบเสนอ · อนุมัติ แท็บใบลา', 'leave'), ('approve-tab-ot', 'แบบเสนอ · อนุมัติ แท็บ OT', 'ot'), ('approve-confirm', 'แบบเสนอ · ยืนยันอนุมัติ OT ทั้งหมด', 'confirm')]
with sync_playwright() as p:
    browser = p.chromium.launch()
    page = browser.new_context(viewport={'width': 375, 'height': 812}, device_scale_factor=2).new_page()
    page.goto(f'{BASE}/demo-liff/70011')
    for key, title, state in STATES:
        page.goto(f'{BASE}/liff/approve', wait_until='networkidle'); page.evaluate('document.fonts.ready')
        page.evaluate(RESHAPE, state)
        data = page.evaluate(EXTRACT); data['name'] = title
        json.dump(data, open(f'{OUT}/{key}.json', 'w', encoding='utf-8'), ensure_ascii=False)
        page.screenshot(path=f'{OUT}/{key}.real.png', full_page=state != 'confirm')
        print(key, data['height'], data['notes'])
    browser.close()
