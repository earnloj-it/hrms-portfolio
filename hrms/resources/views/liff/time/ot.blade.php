@extends('liff.layout')
@section('title', 'ขอทำ OT')
@section('back', route('liff.time'))
@section('backLabel', 'แจ้งเวลา')
@section('content')
    <form method="post" action="{{ route('liff.ot') }}">
        @csrf
        <section>
            <label for="date">วันที่ทำ OT</label>
            <input id="date" type="date" name="work_date" value="{{ old('work_date', today()->toDateString()) }}" min="{{ today()->toDateString() }}" max="{{ today()->addDays(30)->toDateString() }}" required>
            <div class="two">
                <div><label for="start">เวลาเริ่ม</label><input id="start" type="time" name="start_time" value="{{ old('start_time', $shiftEnd) }}" required></div>
                <div><label for="end">เวลาสิ้นสุด</label><input id="end" type="time" name="end_time" value="{{ old('end_time') }}" required></div>
            </div>
            <label for="reason">งานที่ทำ</label>
            <textarea id="reason" name="reason" maxlength="500" required>{{ old('reason') }}</textarea>
            <p class="muted" style="margin-top:10px">OT ของวันนี้ต้องยื่นก่อน {{ $cutoff }} น. ·@if ($shiftEnd) วันทำงานเริ่มได้ตั้งแต่เลิกกะ {{ $shiftEnd }} น. ·@endif รวมไม่เกิน 36 ชั่วโมงต่อสัปดาห์ · ชั่วโมงที่จ่ายจริงคิดจากเวลาสแกนออก</p>
            <button>ส่งคำขอ OT</button>
        </section>
    </form>
@endsection
