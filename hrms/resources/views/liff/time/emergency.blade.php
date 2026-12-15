@extends('liff.layout')
@section('title', $purchasing ? 'สั่ง OT พนักงานขับรถ' : 'OT ฉุกเฉิน')
@section('back', route('liff.approve'))
@section('backLabel', 'อนุมัติ')
@section('content')
    <form method="post" action="{{ route('liff.ot.emergency') }}">
        @csrf
        <section>
            <label for="employee">พนักงาน</label>
            <select id="employee" name="employee_id" required>
                <option value="">เลือกพนักงาน</option>
                @foreach ($team as $member)<option value="{{ $member->id }}" @selected(old('employee_id') == $member->id)>{{ $member->full_name }}</option>@endforeach
            </select>
            <div class="two">
                <div><label for="start">เวลาเริ่ม</label><input id="start" type="time" name="start_time" value="{{ old('start_time') }}" required></div>
                <div><label for="end">เวลาสิ้นสุด</label><input id="end" type="time" name="end_time" value="{{ old('end_time') }}" required></div>
            </div>
            <label for="reason">งานที่ทำ</label>
            <textarea id="reason" name="reason" maxlength="500" required>{{ old('reason') }}</textarea>
            @if ($purchasing)
                <p class="muted" style="margin-top:10px">OT ของวันนี้ · พนักงานขับรถกดยินยอมใน LINE ก่อนเริ่มทำ · หลังสแกนออก PM ของไซต์ที่สแกนครั้งสุดท้ายเป็นผู้อนุมัติ (ไม่ใช่ไซต์ = หัวหน้าตามสายงาน) · รวมไม่เกิน 36 ชั่วโมงต่อสัปดาห์</p>
                <button>สั่ง OT</button>
            @else
                <p class="muted" style="margin-top:10px">ใช้กับ OT ของวันนี้ที่พนักงานยื่นเองไม่ทัน · มีผลเมื่อพนักงานกดยินยอมใน LINE ก่อนเริ่มทำ · รวมไม่เกิน 36 ชั่วโมงต่อสัปดาห์</p>
                <button>สร้างคำขอ OT ฉุกเฉิน</button>
            @endif
        </section>
    </form>

    @if ($waiting->isNotEmpty())
        <section>
            <h2>รอพนักงานยินยอม</h2>
            @foreach ($waiting as $r)
                <div class="row"><span>{{ $r->employee?->full_name }} <span class="muted">{{ $thai($r->work_date) }}</span></span><b>{{ substr($r->start_time, 0, 5) }}–{{ substr($r->end_time, 0, 5) }}</b></div>
            @endforeach
        </section>
    @endif
@endsection
