@extends('liff.layout')
@section('title', 'ปิดหน้าจอแล้ว')
@section('content')
    <section>
        <p>ไม่มีการใช้งานเกิน 10 นาที ระบบปิดหน้าจอให้เพื่อความปลอดภัยของข้อมูลของคุณ</p>
        <a class="btn" href="{{ route('liff.entry') }}">เปิดใหม่</a>
    </section>
@endsection
