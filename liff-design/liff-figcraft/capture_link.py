# เก็บหน้า "ผูกบัญชี" — หน้านี้ขึ้นเฉพาะเมื่อบัญชี LINE ยังไม่ผูกกับพนักงาน
# วิธี: เข้าเป็นพนักงานตัวอย่าง แล้วถอดการผูกในฐานข้อมูลตัวอย่างชั่วคราว เก็บหน้า แล้วใส่คืน
# ใช้: python capture_link.py <base-url> <outdir> <ไฟล์ sqlite ตัวอย่าง> [รหัสพนักงาน]   (ห้ามใช้กับฐานข้อมูลจริง)
import json, sqlite3, sys
from playwright.sync_api import sync_playwright
from capture import EXTRACT

BASE, OUT, DB = sys.argv[1].rstrip('/'), sys.argv[2], sys.argv[3]
CODE = sys.argv[4] if len(sys.argv) > 4 else '65012'
with sync_playwright() as p:
    browser = p.chromium.launch()
    page = browser.new_context(viewport={'width': 375, 'height': 812}, device_scale_factor=2).new_page()
    page.goto(f'{BASE}/demo-liff/{CODE}')
    db = sqlite3.connect(DB)
    (line_id,) = db.execute('select line_user_id from employees where employee_code = ?', (CODE,)).fetchone()
    try:
        db.execute('update employees set line_user_id = null where employee_code = ?', (CODE,)); db.commit()
        page.goto(f'{BASE}/liff/link', wait_until='networkidle')
        page.evaluate('document.fonts.ready')
        data = page.evaluate(EXTRACT)
    finally:
        db.execute('update employees set line_user_id = ? where employee_code = ?', (line_id, CODE)); db.commit()
    print(data['url'], data['notes'])
    if data['url'] == '/liff/link':
        data['name'] = 'ผูกบัญชี'
        json.dump(data, open(f'{OUT}/link.json', 'w', encoding='utf-8'), ensure_ascii=False)
        page.screenshot(path=f'{OUT}/link.real.png', full_page=True)
    browser.close()
