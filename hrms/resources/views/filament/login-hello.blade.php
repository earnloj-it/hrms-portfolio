{{-- มาสคอตใช้เฉพาะจุด (PRODUCT.md › Brand Commitments): หน้า login เป็นจุดแรก — แสดงเมื่อมีไฟล์ public/images/pb-mascot.png --}}
<div class="pb-login-hello">
    @if (file_exists(public_path('images/pb-mascot.png')))
        <img src="{{ asset('images/pb-mascot.png') }}" alt="">
    @endif
    <p><b>สวัสดีครับ</b>เข้าระบบด้วยรหัสพนักงานของคุณ — ลงเวลา ยื่นลา ขอ OT ได้จากมือถือ</p>
</div>
