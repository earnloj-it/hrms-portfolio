"""ทดสอบลงเวลาสำรองโหมดภาพถ่าย (ยังไม่เปิดสแกนใบหน้า — เหมือนเครื่องจริงตอนนี้) บนเครื่องตัวอย่างพอร์ต 8768 (deploy/liff-serve.cmd photo)

    python tests/e2e/photo_checkin.py

กล้องสดในวงรีจับภาพเองตอนกดเข้างาน แล้วเก็บภาพไว้ให้ฝ่ายบุคคลตรวจ · ภาพหน้าจออยู่ที่ tests/e2e/test-results/photo/
"""
import sys

from playwright.sync_api import expect, sync_playwright

import face_checkin as f

f.BASE = 'http://localhost:8768'
SHOTS = f.ROOT / 'tests/e2e/test-results/photo'


def main() -> None:
    SHOTS.mkdir(parents=True, exist_ok=True)
    assert 'READY' in f.tinker(f.SETUP)
    with sync_playwright() as pw:
        # ไม่ต้องบันทึกใบหน้า: 70090 (ยังไม่บันทึก) ลงเวลาได้เลยด้วยภาพจากกล้องสด
        browser, page = f.phone(pw, '70090', 'face-a.mjpeg')
        f.camera_ready(page)
        expect(page.get_by_role('heading', name='ภาพถ่ายหน้างาน')).to_be_visible()
        expect(page.get_by_role('link', name='บันทึกใบหน้า')).to_have_count(0)
        page.screenshot(path=SHOTS / '1-camera.png', full_page=True)
        page.get_by_role('button', name='เข้างาน').click()
        expect(page.locator('.note.ok')).to_be_visible(timeout=30000)
        page.screenshot(path=SHOTS / '2-punched.png', full_page=True)
        browser.close()

        # ไม่ให้สิทธิ์กล้อง → ถ่ายด้วยแอปกล้องแทนได้
        browser, page = f.phone(pw, '70090', camera=False)
        expect(page.get_by_text('เปิดกล้องไม่ได้')).to_be_visible()
        expect(page.locator('#selfie')).to_be_visible()
        page.screenshot(path=SHOTS / '3-camera-denied.png', full_page=True)
        browser.close()

    saved = f.tinker(r"$p = App\Models\AttendancePunch::where('pin', '70090')->where('source', 'gps')->latest('id')->first(); echo 'PUNCH='.json_encode([$p->face_distance, filesize(storage_path('app/private/'.$p->selfie_path)) > 5000]);")
    assert 'PUNCH=[null,true]' in saved, saved
    print('ผ่านทุกกรณี — ภาพหน้าจออยู่ที่', SHOTS)


if __name__ == '__main__':
    sys.exit(main())
