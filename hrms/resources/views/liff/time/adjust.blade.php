@extends('liff.layout')
@section('title', 'ใบบันทึกเวลา')
@section('back', route('liff.time'))
@section('backLabel', 'แจ้งเวลา')
@section('content')
    <section>
        <form method="get" action="{{ route('liff.adjust') }}">
            <label for="date">วันที่ไม่ได้สแกน</label>
            <input id="date" type="date" name="work_date" value="{{ $date->toDateString() }}" min="{{ $earliest->toDateString() }}" max="{{ today()->addDays(30)->toDateString() }}" onchange="this.form.submit()">
        </form>
        <p class="muted" style="margin-top:8px">ย้อนหลังได้ถึง {{ $thai($earliest) }} (2 วันทำงาน) · ล่วงหน้าได้เฉพาะงานนอกสถานที่หรือประชุมนอกบริษัท</p>
        <div class="row" style="border-top:1px solid var(--line);padding-top:9px">
            <span>เวลาที่ระบบมีของ {{ $thai($date) }}</span>
            <b>{{ $day?->first_in?->format('H:i') ?? '–' }} ถึง {{ $day?->last_out?->format('H:i') ?? '–' }}</b>
        </div>
    </section>

    <form method="post" action="{{ route('liff.adjust') }}" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="work_date" value="{{ $date->toDateString() }}">
        <section>
            <fieldset>
                <legend class="req">จุดเวลาที่ไม่ได้สแกน <span class="muted">(เลือกได้หลายจุด)</span></legend>
                @foreach ($points as $point => $time)
                    <label class="pick">
                        <input type="checkbox" name="points[]" value="{{ $point }}" @checked(in_array($point, old('points', []), true)) @disabled(in_array($time, $taken, true) || in_array($point, $scanned, true))>
                        <span>{{ \App\Http\Controllers\Liff\TimeController::pointLabel($point) }} {{ $time }}@if (in_array($time, $taken, true))<small>มีใบบันทึกเวลาของจุดนี้แล้ว</small>@elseif (in_array($point, $scanned, true))<small>มีเวลาสแกนของจุดนี้แล้ว</small>@endif</span>
                    </label>
                @endforeach
            </fieldset>
            <label for="cause">สาเหตุ</label>
            <select id="cause" name="cause" required>
                <option value="">เลือกสาเหตุ</option>
                @foreach ($causes as $code => $label)<option value="{{ $code }}" @selected(old('cause') === $code)>{{ $label }}</option>@endforeach
            </select>
            <label for="detail">สถานที่ปฏิบัติงานและรายละเอียดงาน <span class="muted">(ต้องกรอกเมื่อเป็นงานนอกสถานที่หรือประชุม)</span></label>
            <textarea id="detail" name="detail" maxlength="500">{{ old('detail') }}</textarea>
            <label for="attachment">หลักฐาน <span class="muted">(ต้องแนบเมื่อเครื่องเสีย งานนอกสถานที่ หรือประชุม)</span></label>
            <input id="attachment" type="file" name="attachment" accept="image/*,application/pdf">
            <p class="muted" style="margin-top:10px">เวลาที่บันทึกเพิ่มเท่ากับเวลาของจุดสแกนที่เลือก ต้องผ่านหัวหน้างานและฝ่ายบุคคลอนุมัติ</p>
            <button>ส่งใบบันทึกเวลา</button>
        </section>
    </form>
@endsection
