{{-- ช่องรับทราบประกาศความเป็นส่วนตัว ใช้ร่วมหน้าผูกบัญชีและหน้าขอความยินยอม --}}
<fieldset>
    <legend>ข้อมูลส่วนบุคคล (PDPA)</legend>
    <p class="muted">บริษัทเก็บข้อมูลของคุณเพื่อลงเวลา คิดเงินเดือน ลางาน และงานบุคคล ตาม<a href="{{ route('liff.privacy') }}">ประกาศความเป็นส่วนตัว</a></p>
    <label class="pick"><input type="checkbox" name="privacy" value="1" required @checked(old('privacy'))><span>ข้าพเจ้าอ่านและรับทราบประกาศความเป็นส่วนตัวแล้ว</span></label>
</fieldset>
