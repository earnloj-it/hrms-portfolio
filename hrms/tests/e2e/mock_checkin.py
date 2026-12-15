"""ทดสอบโหมดทดลองสแกนใบหน้า (HR_FACE_MOCK — ยังไม่มีเครื่องรัน deepface) บนเครื่องตัวอย่างพอร์ต 8769 (deploy/liff-serve.cmd mock)

    python tests/e2e/mock_checkin.py

ขั้นตอนเหมือนระบบจริง: ยินยอม → บันทึกใบหน้า (เก็บภาพเข้ารหัส) → สแกนตอนลงเวลา แต่ยังไม่เทียบใบหน้า
ภาพหน้าจออยู่ที่ tests/e2e/test-results/mock/
"""
import sys

from playwright.sync_api import expect, sync_playwright

import face_checkin as f

f.BASE = 'http://localhost:8769'
SHOTS = f.ROOT / 'tests/e2e/test-results/mock'


def main() -> None:
    SHOTS.mkdir(parents=True, exist_ok=True)
    assert 'READY' in f.tinker(f.SETUP)
    with sync_playwright() as pw:
        browser, page = f.phone(pw, '70090', 'face-a.mjpeg')
        expect(page.get_by_text('ยังไม่ได้บันทึกใบหน้า')).to_be_visible()
        expect(page.get_by_role('button', name='เข้างาน')).to_have_count(0)
        page.screenshot(path=SHOTS / '1-need-enroll.png', full_page=True)
        page.get_by_role('link', name='บันทึกใบหน้า').click()
        page.get_by_role('checkbox').check()
        page.screenshot(path=SHOTS / '2-consent.png', full_page=True)
        page.get_by_role('button', name='ถัดไป').click()
        f.camera_ready(page)
        page.screenshot(path=SHOTS / '3-capture.png', full_page=True)
        page.get_by_role('button', name='บันทึกใบหน้า').click()
        expect(page.get_by_text('บันทึกใบหน้าแล้ว ลงเวลาสำรองได้เลย')).to_be_visible()
        f.camera_ready(page)
        expect(page.get_by_role('heading', name='สแกนใบหน้า')).to_be_visible()
        expect(page.get_by_text('ตรวจด้วยตา')).to_have_count(0)
        page.screenshot(path=SHOTS / '4-scan-ready.png', full_page=True)
        page.get_by_role('button', name='เข้างาน').click()
        expect(page.locator('.note.ok')).to_contain_text('ลงเวลาเข้างาน')
        page.screenshot(path=SHOTS / '5-punched.png', full_page=True)
        page.goto(f'{f.BASE}/liff/time/face')
        expect(page.get_by_text('บันทึกใบหน้าแล้วเมื่อ')).to_be_visible()
        page.screenshot(path=SHOTS / '6-enrolled.png', full_page=True)
        browser.close()

    saved = f.tinker(r"$e = App\Models\Employee::where('employee_code', '70090')->first(); $face = App\Models\EmployeeFace::where('employee_id', $e->id)->first(); $raw = Storage::disk('local')->get(App\Models\EmployeeFace::photoPath($e->id)); echo 'FACE='.json_encode([$face->model, str_starts_with($raw, 'eyJ'), strlen(Crypt::decryptString($raw)) > 5000, App\Models\AttendancePunch::where('pin', '70090')->latest('id')->first()->selfie_path !== null]);")
    assert 'FACE=["mock",true,true,true]' in saved, saved   # ภาพใบหน้าเก็บแบบเข้ารหัส เปิดกลับได้ · ภาพตอนลงเวลายังเก็บ
    print('ผ่านทุกกรณี — ภาพหน้าจออยู่ที่', SHOTS)


if __name__ == '__main__':
    sys.exit(main())
