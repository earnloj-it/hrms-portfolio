@extends('liff.layout')
@section('title', 'ความยินยอมข้อมูลส่วนบุคคล')
@section('content')
    <section>
        <p>ก่อนใช้งานต่อ กรุณาอ่านและกดยินยอมตามประกาศความเป็นส่วนตัวของบริษัท</p>
        <form method="post" action="{{ route('liff.consent') }}">
            @csrf
            @include('liff.partials.consent')
            <button type="submit">ยืนยัน</button>
        </form>
    </section>
@endsection
