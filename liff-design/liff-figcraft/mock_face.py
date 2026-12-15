# แบบเสนอ (ยังไม่มีในโค้ด): ลงเวลาสำรองด้วยการสแกนใบหน้า แทนภาพถ่ายหน้างาน + หน้าบันทึกใบหน้าครั้งแรก
# ยึดการ์ด "พิกัดลงเวลา" ที่ผู้ใช้แก้ไว้ในเฟรม "ลงเวลานอกสถานที่" (14 ธ.ค. 2569)
# วิธี: เปิดหน้าลงเวลาสำรองจริงในเครื่องตัวอย่าง แล้วจัดหน้าใหม่ด้วย CSS ชุดเดิมก่อนเก็บโครง  ·  ใช้: python mock_face.py <base-url> <outdir>
import json, sys
from playwright.sync_api import sync_playwright
from capture import EXTRACT

BASE, OUT = sys.argv[1].rstrip('/'), sys.argv[2]
RESHAPE = r'''(state) => {
  const main = document.querySelector('main'), h1 = document.querySelector('h1'), back = document.querySelector('a.back');
  const place = `<section><h2>พิกัดลงเวลา</h2>
      <div class="row"><span>จุดลงเวลา</span><b>ลานจอดรถ สำนักงานใหญ่</b></div>
      <div class="row"><span>ระยะห่างจากจุด</span><b>55 ม. (รัศมี 150 ม.)</b></div>
      <p class="muted" style="margin:10px 0 0">ความแม่นยำ GPS ±15 เมตร</p></section>`;
  const today = (rows) => `<section><h2>เวลาของวันนี้</h2>${rows || '<p class="muted">ยังไม่มีเวลาของวันนี้</p>'}</section>`;
  // กรอบกล้อง: วงรีให้วางใบหน้า — ในโค้ดจริงเป็น <video> จากกล้องหน้า
  const camera = (hint) => `<div class="cam" style="margin:4px auto 12px;width:200px;height:250px;border-radius:50%;border:3px solid var(--hr);background:var(--hr-pale)"></div>
      <p class="muted" style="text-align:center;margin:0 0 4px">${hint}</p>`;
  const screens = {
    'need-enroll': () => place + `<section><h2>สแกนใบหน้า</h2>
        <div class="note warn" style="margin:0 0 12px">ยังไม่ได้บันทึกใบหน้า ต้องบันทึกก่อนจึงจะลงเวลาสำรองได้</div>
        <a class="btn" style="margin-top:0">บันทึกใบหน้า</a>
        <p class="muted" style="margin:10px 0 0">ทำครั้งเดียว ใช้เวลาไม่ถึง 1 นาที</p></section>` + today(),
    'consent': () => `<section><p>ระบบจะถ่ายภาพใบหน้าของคุณ 1 ครั้ง แล้วเก็บเป็นแม่แบบใบหน้า เพื่อใช้ยืนยันว่าเป็นคุณทุกครั้งที่ลงเวลาสำรอง</p>
        <div class="row"><span>ใช้ทำอะไร</span><b>ยืนยันตัวตอนลงเวลาสำรองเท่านั้น</b></div>
        <div class="row"><span>เก็บที่ไหน</span><b>เครื่องของบริษัท</b></div>
        <div class="row"><span>ลบเมื่อไร</span><b>เมื่อถอนความยินยอมหรือพ้นสภาพ</b></div>
        <fieldset style="margin-top:14px"><legend>ข้อมูลชีวภาพ (PDPA)</legend>
          <label class="pick"><input type="checkbox" checked><span>ข้าพเจ้ายินยอมให้บริษัทเก็บและใช้ข้อมูลใบหน้าเพื่อยืนยันตัวตนในการลงเวลา</span></label></fieldset>
        <button>ถัดไป</button>
        <p class="muted" style="margin:10px 0 0">ไม่ยินยอมก็ได้ ใช้เครื่องสแกนหรือยื่นใบบันทึกเวลาแทน</p></section>`,
    'capture': () => `<section>${camera('วางใบหน้าให้อยู่ในกรอบ มองตรงที่กล้อง')}
        <button class="ok">บันทึกใบหน้า</button></section>
      <section><h2>ให้สแกนผ่านง่าย</h2>
        <div class="row"><span>ถอดหน้ากาก แว่นกันแดด และหมวก</span></div>
        <div class="row"><span>อยู่ในที่สว่าง ไม่ย้อนแสง</span></div>
        <div class="row"><span>ถือโทรศัพท์ระดับสายตา</span></div></section>`,
    'ready': () => place + `<section><h2>สแกนใบหน้า</h2>${camera('วางใบหน้าในกรอบ แล้วกดปุ่มเพื่อลงเวลา')}
        <div class="acts"><button class="ok">เข้างาน</button><button>ออกงาน</button></div></section>`
        + today('<div class="row"><span>เครื่องสแกน</span><b>07:52</b></div>'),
    'denied': () => place + `<section><h2>สแกนใบหน้า</h2>
        <div class="note bad" style="margin:0 0 12px">เปิดกล้องไม่ได้ กรุณาอนุญาตให้ LINE ใช้กล้อง แล้วเปิดหน้านี้ใหม่</div>
        <div class="row"><span>iPhone</span><b>ตั้งค่า › LINE › กล้อง</b></div>
        <div class="row"><span>Android</span><b>ตั้งค่า › แอป › LINE › สิทธิ์</b></div>
        <a class="btn ghost">ถ่ายภาพด้วยแอปกล้องแทน</a></section>` + today(),
    'mismatch': () => `<div class="note bad" role="alert"><ul><li>ใบหน้าไม่ตรงกับที่บันทึกไว้ ลองใหม่ในที่สว่าง ถ้ายังไม่ผ่านให้ยื่นใบบันทึกเวลา</li></ul></div>` + place
        + `<section><h2>สแกนใบหน้า</h2>${camera('วางใบหน้าให้อยู่ในกรอบ มองตรงที่กล้อง')}
        <div class="acts"><button class="ok">เข้างาน</button><button>ออกงาน</button></div>
        <a class="btn ghost">ยื่นใบบันทึกเวลาแทน</a></section>` + today(),
  };
  const enroll = state === 'consent' || state === 'capture';
  h1.textContent = enroll ? 'บันทึกใบหน้า' : 'ลงเวลาสำรอง';
  if (enroll) back.lastChild.textContent = 'ลงเวลาสำรอง';
  main.innerHTML = screens[state]();
}'''
STATES = [('face-need-enroll', 'แบบเสนอ · ลงเวลาสำรอง ยังไม่บันทึกใบหน้า', 'need-enroll'), ('face-consent', 'แบบเสนอ · บันทึกใบหน้า ขอความยินยอม', 'consent'),
          ('face-capture', 'แบบเสนอ · บันทึกใบหน้า ถ่ายภาพ', 'capture'), ('face-ready', 'แบบเสนอ · ลงเวลาสำรอง สแกนใบหน้า', 'ready'),
          ('face-mismatch', 'แบบเสนอ · ลงเวลาสำรอง ใบหน้าไม่ตรง', 'mismatch'),
          ('face-denied', 'แบบเสนอ · ลงเวลาสำรอง ไม่ได้สิทธิ์ใช้กล้อง', 'denied')]
with sync_playwright() as p:
    browser = p.chromium.launch()
    page = browser.new_context(viewport={'width': 375, 'height': 812}, device_scale_factor=2).new_page()
    page.goto(f'{BASE}/demo-liff/70012')
    for key, title, state in STATES:
        page.goto(f'{BASE}/liff/time/checkin', wait_until='networkidle'); page.evaluate('document.fonts.ready')
        page.evaluate(RESHAPE, state)
        data = page.evaluate(EXTRACT); data['name'] = title
        json.dump(data, open(f'{OUT}/{key}.json', 'w', encoding='utf-8'), ensure_ascii=False)
        page.screenshot(path=f'{OUT}/{key}.real.png', full_page=True)
        print(key, data['height'], data['notes'])
    browser.close()
