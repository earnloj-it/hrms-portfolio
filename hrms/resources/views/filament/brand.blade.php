{{-- โลโก้บน topbar / หน้า login: ใช้ไฟล์จริง public/images/acme-logo.png ถ้ามี ไม่งั้นใช้เครื่องหมายสำรอง (ไม่ใช่โลโก้จริง) --}}
<span class="pb-brand">
    @if (file_exists(public_path('images/acme-logo.png')))
        <img src="{{ asset('images/acme-logo.png') }}" alt="Acme Construction">
        <span class="pb-brand-hr">HR<small>ลงเวลา · ลา · OT</small></span>
    @else
        <svg viewBox="0 0 26 20" aria-hidden="true"><rect x="0" y="2" width="11" height="16" fill="#A9DDF0"/><rect x="13" y="2" width="13" height="16" rx="6" fill="#0878A4"/></svg>
        <span>ACME HR<small>ลงเวลา · ลา · OT</small></span>
    @endif
</span>
