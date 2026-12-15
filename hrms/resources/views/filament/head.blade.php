{{-- ฉีดใน <head> ของทุกหน้า panel: PWA + สีแถบเบราว์เซอร์ + ตัวแปรมาสคอต (เมื่อมีไฟล์) --}}
<link rel="manifest" href="{{ route('manifest') }}">
<meta name="theme-color" content="#0878A4">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="ACME HR">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<link rel="apple-touch-icon" href="{{ file_exists(public_path('images/acme-mark.png')) ? asset('images/acme-mark.png') : asset('images/acme-mark-fallback.svg') }}">
@if (file_exists(public_path('images/pb-mascot.png')))
    <script>document.documentElement.style.setProperty('--pb-mascot', 'url({{ asset('images/pb-mascot.png') }})')</script>
@endif
