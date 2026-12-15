"""ทดสอบลงเวลา GPS ทั้งเส้นบนเครื่องตัวอย่าง (deploy/liff-serve.cmd พอร์ต 8767, database/liff-review.sqlite) — ห้ามชี้ไปเครื่องจริง

    python tests/e2e/gps_checkin.py

HR ตั้งจุดลงเวลาในเว็บ (เปิดให้แผนกพนักงานขับรถ + ไซต์ Alpha) แล้วพนักงานลงเวลาผ่านหน้า LIFF ด้วยพิกัดปลอม
เครื่องตัวอย่างเปิดสแกนใบหน้า (HR_FACE_URL → deepface ในเครื่อง 127.0.0.1:5005): สคริปต์บันทึกใบหน้าให้พนักงานจากภาพใน tests/e2e/fixtures
แล้วใช้กล้องปลอมของ Chromium เล่นภาพเดียวกัน · กรณีของการสแกนใบหน้าเองอยู่ใน face_checkin.py
ภาพหน้าจอมือถือ 375x812 อยู่ที่ tests/e2e/test-results/gps/
"""
import os
import struct
import subprocess
import sys
import zlib
from pathlib import Path

from playwright.sync_api import expect, sync_playwright

ROOT = Path(__file__).resolve().parents[2]
BASE = 'http://localhost:8767'
SHOTS = ROOT / 'tests/e2e/test-results/gps'
POINT = 'ลานจอดรถ (ทดสอบ GPS)'
LAT, LNG = 7.8804, 98.3923
INSIDE = {'latitude': LAT + 0.0005, 'longitude': LNG, 'accuracy': 15}   # ~55 ม.
OUTSIDE = {'latitude': LAT + 0.01, 'longitude': LNG, 'accuracy': 15}    # ~1.1 กม.
MOBILE = {'width': 375, 'height': 812}

# ข้อมูลตั้งต้นในฐานตัวอย่าง: แผนกพนักงานขับรถ + คนขับ 70090 · ล้างจุด/เครื่องของรอบก่อน เพื่อรันซ้ำได้
SETUP = r'''
$d = App\Models\Department::firstOrCreate(['code' => 'DRV'], ['name' => 'แผนกพนักงานขับรถ']);
App\Models\Employee::updateOrCreate(['employee_code' => '70090'], ['scan_pin' => '70090', 'first_name' => 'สมชาย', 'last_name' => 'ขับดี', 'department_id' => $d->id, 'site_id' => null, 'status' => 'active']);
App\Models\CheckinLocation::where('name', 'ลานจอดรถ (ทดสอบ GPS)')->delete();
$ids = App\Models\Employee::whereIn('employee_code', ['70090', '65012', '66003'])->pluck('id');
App\Models\EmployeeDevice::whereIn('employee_id', $ids)->delete();
App\Models\AttendancePunch::whereIn('pin', ['70090', '65012'])->where('source', 'gps')->where('punched_at', '>', now()->subMinutes(2))->delete();
foreach (App\Models\Employee::whereIn('employee_code', ['70090', '65012'])->get() as $e) {
    App\Models\EmployeeFace::where('employee_id', $e->id)->delete();
    app(App\Services\FaceService::class)->enroll($e, new Illuminate\Http\UploadedFile(base_path('tests/e2e/fixtures/face-a.mjpeg'), 'face.jpg', 'image/jpeg', null, true));
}
echo 'ADMIN='.App\Models\User::role('hr_manager')->value('email');
'''


def artisan_setup() -> str:
    env = os.environ | {'PHP_INI_SCAN_DIR': r'C:\Users\user\.acmehrms-php', 'DB_CONNECTION': 'sqlite',
                        'DB_DATABASE': str(ROOT / 'database/liff-review.sqlite'), 'APP_ENV': 'local', 'HR_FACE_URL': 'http://127.0.0.1:5005'}
    out = subprocess.run(['php', 'artisan', 'tinker', '--execute', SETUP], cwd=ROOT, env=env, capture_output=True, text=True, encoding='utf-8').stdout
    assert 'ADMIN=' in out, out
    return out.split('ADMIN=')[1].strip()


def png() -> bytes:
    def chunk(kind: bytes, data: bytes) -> bytes:
        return struct.pack('>I', len(data)) + kind + data + struct.pack('>I', zlib.crc32(kind + data))
    row = b'\x00' + b'\x80\x90\xa0' * 8
    return b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', 8, 8, 8, 2, 0, 0, 0)) + chunk(b'IDAT', zlib.compress(row * 8)) + chunk(b'IEND', b'')


def pick(page, label: str, option: str) -> None:
    """เลือกตัวเลือกในช่องเลือกหลายค่าของ Filament"""
    page.keyboard.press('Tab')  # ช่องพิกัดส่งค่าตอน blur — รอให้หน้าวาดใหม่เสร็จก่อน ไม่งั้นรายการที่เปิดไว้ถูกปิด
    page.wait_for_load_state('networkidle')
    field = page.locator('.fi-fo-field', has=page.get_by_text(label, exact=True))
    field.locator('.fi-select-input-btn, .fi-select-input-ctn, .fi-input-wrp').first.click()
    field.get_by_role('option', name=option).click()
    page.keyboard.press('Escape')


def admin_creates_point(browser, email: str) -> None:
    ctx = browser.new_context(viewport=MOBILE, locale='th-TH')
    page = ctx.new_page()
    page.goto(f'{BASE}/demo-login/{email}')
    page.goto(f'{BASE}/admin/scanners/checkin-locations/create')
    page.get_by_label('ชื่อจุด').fill(POINT)
    page.get_by_label('รัศมี (เมตร)').fill('150')
    page.get_by_label('ละติจูด').fill(str(LAT))
    page.get_by_label('ลองจิจูด').fill(str(LNG))
    pick(page, 'หน่วยงานที่ลงเวลาที่จุดนี้ได้', 'แผนกพนักงานขับรถ')
    pick(page, 'ไซต์งานอื่นที่ลงเวลาที่จุดนี้ได้', 'Alpha')
    page.screenshot(path=SHOTS / '1-admin-create-point.png', full_page=True)
    page.get_by_role('button', name='บันทึก', exact=True).click()
    page.wait_for_url('**/edit')
    page.goto(f'{BASE}/admin/scanners/checkin-locations')
    expect(page.get_by_text(POINT)).to_be_visible()
    expect(page.get_by_text('แผนกพนักงานขับรถ').first).to_be_visible()
    page.screenshot(path=SHOTS / '2-admin-point-list.png', full_page=True)
    ctx.close()


def employee(browser, code: str, position: dict):
    ctx = browser.new_context(viewport=MOBILE, locale='th-TH', geolocation=position, permissions=['geolocation', 'camera'])
    page = ctx.new_page()
    page.goto(f'{BASE}/demo-liff/{code}')
    if page.get_by_role('checkbox').count():  # เข้าครั้งแรก: รับทราบประกาศความเป็นส่วนตัวก่อน
        page.get_by_role('checkbox').check()
        page.get_by_role('button', name='ยืนยัน').click()
        page.wait_for_load_state()
    page.goto(f'{BASE}/liff/time/checkin')
    return ctx, page


def punch(page, button: str = 'เข้างาน') -> None:
    expect(page.locator('#place')).to_be_visible()
    page.wait_for_function("document.querySelector('#cam video')?.videoWidth > 0")
    page.wait_for_timeout(400)   # ให้เฟรมแรกของกล้องขึ้นก่อนจับภาพ
    page.get_by_role('button', name=button, exact=True).click()
    page.wait_for_load_state()


def main() -> None:
    SHOTS.mkdir(parents=True, exist_ok=True)
    email = artisan_setup()
    with sync_playwright() as p:
        browser = p.chromium.launch(args=['--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream',
                                          f"--use-file-for-fake-video-capture={ROOT / 'tests/e2e/fixtures/face-a.mjpeg'}"])
        admin_creates_point(browser, email)

        # คนขับ (ได้สิทธิ์ผ่านแผนก) นอกรัศมี → ลงไม่ได้
        ctx, page = employee(browser, '70090', OUTSIDE)
        expect(page.get_by_text(POINT)).to_be_visible()
        punch(page)
        expect(page.get_by_text('อยู่นอกพื้นที่ลงเวลา')).to_be_visible()
        page.screenshot(path=SHOTS / '3-liff-outside-radius.png', full_page=True)
        # เครื่องเดิม ขยับเข้ารัศมี → ลงได้
        ctx.set_geolocation(INSIDE)
        page.goto(f'{BASE}/liff/time/checkin')
        punch(page)
        expect(page.get_by_text('ลงเวลาเข้างาน')).to_be_visible()
        expect(page.locator('.row', has_text='ลงเวลาสำรอง').last).to_be_visible()  # ขึ้นในเวลาของวันนี้
        page.screenshot(path=SHOTS / '4-liff-driver-by-department-ok.png', full_page=True)
        ctx.close()

        # พนักงานไซต์ Alpha (ได้สิทธิ์ผ่านไซต์งาน) ในรัศมี → ลงได้
        ctx, page = employee(browser, '65012', INSIDE)
        punch(page)
        expect(page.get_by_text('ลงเวลาเข้างาน')).to_be_visible()
        page.screenshot(path=SHOTS / '5-liff-by-site-ok.png', full_page=True)
        ctx.close()

        # พนักงานไซต์ Bravo (ไม่อยู่แผนก/ไซต์ที่เปิด) ยืนอยู่ในรัศมี → ไม่มีสิทธิ์ ไม่มีปุ่มลงเวลา และยิงตรงก็ถูกปฏิเสธ
        ctx, page = employee(browser, '66003', INSIDE)
        expect(page.get_by_text('ยังไม่มีจุดลงเวลาที่คุณมีสิทธิ์')).to_be_visible()
        expect(page.get_by_role('button', name='เข้างาน', exact=True)).to_have_count(0)
        page.screenshot(path=SHOTS / '6-liff-no-permission.png', full_page=True)
        token = page.locator('meta[name=csrf-token]').get_attribute('content') if page.locator('meta[name=csrf-token]').count() else None
        if token:
            r = ctx.request.post(f'{BASE}/liff/time/checkin', multipart={'_token': token, 'direction': 'in', 'latitude': str(INSIDE['latitude']), 'longitude': str(LNG), 'accuracy': '15',
                                                                         'selfie': {'name': 'me.png', 'mimeType': 'image/png', 'buffer': png()}})
            assert 'มีสิทธิ์ — ติดต่อ HR' in r.text(), 'ยิงตรงควรถูกปฏิเสธด้วยข้อความจากเซิร์ฟเวอร์'
        else:
            print('ข้าม: ไม่มี csrf meta ในหน้า จึงไม่ได้ยิงตรง (PHPUnit ครอบคลุมแล้ว)')
        ctx.close()
        browser.close()
    print(f'ผ่านทั้งหมด — ภาพอยู่ที่ {SHOTS}')


if __name__ == '__main__':
    sys.stdout.reconfigure(encoding='utf-8')
    main()
