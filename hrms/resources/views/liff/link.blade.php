@extends('liff.layout')
@section('title', 'ผูกบัญชีพนักงาน')
@section('content')
    <section>
        <p>ผูก LINE นี้กับรหัสพนักงานของคุณ ทำครั้งเดียว</p>
        <p class="muted">กรอกข้อมูลของคุณให้ตรงกับทะเบียนพนักงาน</p>
        <form method="post" action="{{ route('liff.link') }}">
            @csrf
            <label for="employee_code">รหัสพนักงาน</label>
            <input id="employee_code" name="employee_code" value="{{ old('employee_code') }}" inputmode="numeric" autocomplete="off" required maxlength="30">
            <label for="id4">เลขบัตรประชาชน 4 ตัวท้าย</label>
            <input id="id4" name="id4" inputmode="numeric" autocomplete="off" maxlength="4" pattern="[0-9]{4}" @error('code') aria-describedby="link-error" @enderror>
            <fieldset style="border:0;padding:0;margin:0">
                <legend style="padding:0">วันเกิด</legend>
                <div style="display:flex;gap:8px">
                    <input name="birth_day" value="{{ old('birth_day') }}" inputmode="numeric" maxlength="2" placeholder="วัน" aria-label="วันเกิด วันที่" style="flex:1;min-width:0">
                    <input name="birth_month" value="{{ old('birth_month') }}" inputmode="numeric" maxlength="2" placeholder="เดือน (1–12)" aria-label="เดือนเกิด เป็นตัวเลข 1 ถึง 12" style="flex:1.4;min-width:0">
                    <input name="birth_year" value="{{ old('birth_year') }}" inputmode="numeric" maxlength="4" placeholder="ปี พ.ศ." aria-label="ปีเกิด พ.ศ." style="flex:1.2;min-width:0">
                </div>
            </fieldset>
            <details style="margin-top:12px" @if ($errors->any() && ! old('birth_year')) open @endif>
                <summary>มีรหัสยืนยันจากฝ่ายบุคคล</summary>
                <label for="code">รหัสยืนยัน 6 หลัก</label>
                <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="20">
                <p class="muted">ใช้เมื่อข้อมูลในทะเบียนไม่ครบ หรือเปลี่ยนบัญชี LINE กรอกรหัสนี้แทนเลขบัตรและวันเกิดได้</p>
            </details>
            @if ($errors->any())<p class="error" id="link-error" role="alert">{{ $errors->first() }}</p>@endif
            @include('liff.partials.consent')
            <button type="submit">ผูกบัญชี</button>
        </form>
    </section>
@endsection
