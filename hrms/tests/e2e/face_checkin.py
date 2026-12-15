"""ทดสอบบันทึกใบหน้า + สแกนใบหน้าตอนลงเวลาสำรอง บนเครื่องตัวอย่าง (พอร์ต 8767) กับ deepface ในเครื่อง (127.0.0.1:5005) — ห้ามชี้ไปเครื่องจริง

    python tests/e2e/face_checkin.py

กล้องเป็นกล้องปลอมของ Chromium ที่เล่นภาพจาก tests/e2e/fixtures (ภาพนักบินอวกาศของ NASA สาธารณสมบัติ จาก scikit-image):
face-a = ภาพตอนบันทึก · face-b = คนเดียวกัน กลับซ้ายขวาและมืดลง · กล้องปลอมค่าเริ่มต้น (ลายทดสอบ) = ไม่มีใบหน้า
ภาพหน้าจอมือถือ 375x812 อยู่ที่ tests/e2e/test-results/face/
"""
import os
import subprocess
import sys
from pathlib import Path

from playwright.sync_api import expect, sync_playwright

ROOT = Path(__file__).resolve().parents[2]
BASE = 'http://localhost:8767'
SHOTS = ROOT / 'tests/e2e/test-results/face'
FIXTURES = ROOT / 'tests/e2e/fixtures'
POINT = 'ลานจอดรถ (ทดสอบ GPS)'
LAT, LNG = 7.8804, 98.3923
INSIDE = {'latitude': LAT + 0.0005, 'longitude': LNG, 'accuracy': 15}   # ~55 ม.
MOBILE = {'width': 375, 'height': 812}
COOKIES: dict = {}

# 70090 = ยังไม่บันทึกใบหน้า · 65012 = บันทึกไว้เป็นแม่แบบสุ่ม (เหมือนเป็นหน้าคนอื่น) ไว้ทดสอบ "ใบหน้าไม่ตรง"
SETUP = r'''
$d = App\Models\Department::firstOrCreate(['code' => 'DRV'], ['name' => 'แผนกพนักงานขับรถ']);
App\Models\Employee::updateOrCreate(['employee_code' => '70090'], ['scan_pin' => '70090', 'first_name' => 'สมชาย', 'last_name' => 'ขับดี', 'department_id' => $d->id, 'site_id' => null, 'status' => 'active']);
App\Models\CheckinLocation::updateOrCreate(['name' => 'ลานจอดรถ (ทดสอบ GPS)'], ['latitude' => 7.8804, 'longitude' => 98.3923, 'radius_m' => 150, 'allow_all_employees' => true, 'is_active' => true]);
$ids = App\Models\Employee::whereIn('employee_code', ['70090', '65012'])->pluck('id', 'employee_code');
App\Models\EmployeeDevice::whereIn('employee_id', $ids)->delete();
App\Models\EmployeeFace::whereIn('employee_id', $ids)->delete();
App\Models\EmployeeFace::create(['employee_id' => $ids['65012'], 'embedding' => array_map(fn () => mt_rand() / mt_getrandmax() - 0.5, range(1, 128)), 'model' => 'SFace', 'consented_at' => now()]);
App\Models\AttendancePunch::whereIn('pin', ['70090', '65012'])->where('source', 'gps')->where('punched_at', '>', now()->subMinutes(2))->delete();
echo 'READY';
'''


def tinker(code: str) -> str:
    env = os.environ | {'PHP_INI_SCAN_DIR': r'C:\Users\user\.acmehrms-php', 'DB_CONNECTION': 'sqlite',
                        'DB_DATABASE': str(ROOT / 'database/liff-review.sqlite'), 'APP_ENV': 'local'}
    return subprocess.run(['php', 'artisan', 'tinker', '--execute', code], cwd=ROOT, env=env, capture_output=True, text=True, encoding='utf-8').stdout


def phone(pw, code: str, video: str | None = None, camera: bool = True):
    """มือถือของพนักงาน 1 เครื่อง: กล้องปลอมเล่นไฟล์ video (None = ลายทดสอบ ไม่มีใบหน้า) · camera=False = ไม่ให้สิทธิ์กล้อง"""
    args = ['--use-fake-device-for-media-stream'] + ([f'--use-file-for-fake-video-capture={FIXTURES / video}'] if video else [])
    browser = pw.chromium.launch(args=args + (['--use-fake-ui-for-media-stream'] if camera else []))
    # คุกกี้ของคนเดิมตามไปทุกรอบ = เครื่องเดิม (กติกา 1 คน 1 เครื่อง) ทั้งที่ต้องเปิดเบราว์เซอร์ใหม่เพื่อเปลี่ยนภาพกล้อง
    ctx = browser.new_context(viewport=MOBILE, locale='th-TH', geolocation=INSIDE, permissions=['geolocation'] + (['camera'] if camera else []), storage_state=COOKIES.get(code))
    page = ctx.new_page()
    if not camera:   # headless ไม่มีหน้าต่างถามสิทธิ์ให้กดปฏิเสธ — จำลองผลของการกดไม่อนุญาต
        page.add_init_script("navigator.mediaDevices.getUserMedia = () => Promise.reject(new DOMException('denied', 'NotAllowedError'))")
    page.goto(f'{BASE}/demo-liff/{code}')
    page.goto(f'{BASE}/liff/time/checkin')
    COOKIES[code] = ctx.storage_state()
    return browser, page


def camera_ready(page) -> None:
    page.wait_for_function("document.querySelector('#cam video')?.videoWidth > 0")
    page.wait_for_timeout(400)   # ให้เฟรมแรกขึ้นจอก่อนถ่ายภาพหน้าจอ


def main() -> None:
    SHOTS.mkdir(parents=True, exist_ok=True)
    assert 'READY' in tinker(SETUP)
    with sync_playwright() as pw:
        # 1) ยังไม่บันทึกใบหน้า → ลงเวลาไม่ได้ → ยินยอม → ถ่ายภาพ → บันทึก
        browser, page = phone(pw, '70090', 'face-a.mjpeg')
        expect(page.get_by_text('ยังไม่ได้บันทึกใบหน้า')).to_be_visible()
        expect(page.locator('#place-distance')).to_contain_text('รัศมี 150 ม.')
        expect(page.locator('#place-name')).to_have_text(POINT)
        expect(page.get_by_role('button', name='เข้างาน')).to_have_count(0)
        page.screenshot(path=SHOTS / '1-need-enroll.png', full_page=True)
        page.get_by_role('link', name='บันทึกใบหน้า').click()
        expect(page.get_by_text('ข้อมูลชีวภาพ (PDPA)')).to_be_visible()
        page.get_by_role('button', name='ถัดไป').click()           # ยังไม่ติ๊กยินยอม = ไม่ไปต่อ กล้องไม่เปิด
        expect(page.locator('#face-capture')).to_be_hidden()
        expect(page.locator('#cam')).to_have_count(0)
        page.screenshot(path=SHOTS / '2-consent.png', full_page=True)
        page.get_by_role('checkbox').check()
        page.get_by_role('button', name='ถัดไป').click()
        camera_ready(page)
        expect(page.locator('#cam-hint')).to_have_text('วางใบหน้าให้อยู่ในกรอบ มองตรงที่กล้อง')
        page.screenshot(path=SHOTS / '3-capture.png', full_page=True)
        page.get_by_role('button', name='บันทึกใบหน้า').click()
        expect(page.get_by_text('บันทึกใบหน้าแล้ว ลงเวลาสำรองได้เลย')).to_be_visible(timeout=60000)   # ครั้งแรก deepface โหลดโมเดล
        browser.close()

        # 2) กล้องไม่เห็นใบหน้า → ไม่ได้ลงเวลา
        browser, page = phone(pw, '70090')
        camera_ready(page)
        page.get_by_role('button', name='เข้างาน').click()
        expect(page.get_by_text('ไม่พบใบหน้าในภาพ')).to_be_visible(timeout=60000)
        page.screenshot(path=SHOTS / '4-no-face.png', full_page=True)
        browser.close()

        # 3) ใบหน้าไม่ตรงกับที่บันทึกไว้ (65012 บันทึกเป็นแม่แบบอื่น)
        browser, page = phone(pw, '65012', 'face-a.mjpeg')
        camera_ready(page)
        page.get_by_role('button', name='เข้างาน').click()
        expect(page.get_by_text('ใบหน้าไม่ตรงกับที่บันทึกไว้')).to_be_visible(timeout=60000)
        expect(page.get_by_role('link', name='ยื่นใบบันทึกเวลาแทน')).to_be_visible()
        page.screenshot(path=SHOTS / '5-mismatch.png', full_page=True)
        browser.close()

        # 4) ไม่ให้สิทธิ์กล้อง → บอกวิธีเปิดสิทธิ์ + ช่องถ่ายด้วยแอปกล้อง
        browser, page = phone(pw, '70090', camera=False)
        expect(page.get_by_text('เปิดกล้องไม่ได้ กรุณาอนุญาตให้ LINE ใช้กล้อง')).to_be_visible()
        expect(page.locator('#selfie')).to_be_visible()
        page.screenshot(path=SHOTS / '6-camera-denied.png', full_page=True)
        browser.close()

        # 5) คนเดิม ภาพต่างสภาพ (กลับด้าน มืดลง) → ผ่าน ลงเวลาได้ ไม่เก็บรูป
        browser, page = phone(pw, '70090', 'face-b.mjpeg')
        camera_ready(page)
        expect(page.locator('#cam-hint')).to_have_text('วางใบหน้าในกรอบ แล้วกดปุ่มเพื่อลงเวลา')
        page.screenshot(path=SHOTS / '7-scan-ready.png', full_page=True)
        page.get_by_role('button', name='เข้างาน').click()
        expect(page.locator('.note.ok')).to_be_visible(timeout=60000)
        expect(page.locator('.row', has_text='ลงเวลาสำรอง').last).to_be_visible()
        page.screenshot(path=SHOTS / '8-punched.png', full_page=True)
        browser.close()

    saved = tinker(r"$p = App\Models\AttendancePunch::where('pin', '70090')->where('source', 'gps')->latest('id')->first(); echo 'PUNCH='.json_encode([$p->selfie_path, (float) $p->face_distance, App\Models\AttendancePunch::where('pin', '65012')->where('source', 'gps')->where('punched_at', '>', now()->subMinutes(5))->count()]);")
    print(saved.split('PUNCH=')[1].strip())
    assert 'PUNCH=[null,0.' in saved and saved.strip().endswith(',0]'), saved
    print('ผ่านทุกกรณี — ภาพหน้าจออยู่ที่', SHOTS)


if __name__ == '__main__':
    sys.exit(main())
