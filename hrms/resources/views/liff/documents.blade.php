@extends('liff.layout')
@section('title', 'ขอเอกสาร')
@section('back', route('liff.me'))
@section('backLabel', 'ข้อมูลของฉัน')
@section('content')
    @php
        $M = \App\Models\DocumentRequest::class;
        $tone = ['submitted' => 'warn', 'accepted' => 'warn', 'sent' => 'ok', 'rejected' => 'bad'];
    @endphp
    @if ($requests->isNotEmpty())
        <section>
            <h2>คำขอของฉัน</h2>
            @foreach ($requests as $r)
                <div class="row">
                    <span>{{ $M::TYPES[$r->type] }}<br><small class="muted">{{ $r->number() }} · ยื่น {{ $r->created_at->format('d/m/') }}{{ $r->created_at->year + 543 }}@if (in_array($r->status, $M::OPEN, true)) · กำหนดเสร็จ {{ $r->dueDate()->format('d/m/') }}{{ $r->dueDate()->year + 543 }}@endif</small></span>
                    <span class="pill {{ $tone[$r->status] ?? '' }}">{{ $M::STATUSES[$r->status] }}</span>
                </div>
                @if ($r->status === 'rejected')<p class="muted">เหตุผล: {{ $r->reject_reason }}</p>@endif
                @if ($r->status === 'submitted')
                    <form method="post" action="{{ route('liff.documents.cancel', $r) }}" onsubmit="return confirm('ยกเลิกคำขอ {{ $r->number() }}?')">@csrf<button class="danger">ยกเลิกคำขอ</button></form>
                @endif
            @endforeach
        </section>
    @endif

    <form method="post" action="{{ route('liff.documents.store') }}">@csrf
        <section>
            <h2>ยื่นคำขอเอกสาร</h2>
            <fieldset>
                <legend>ชนิดเอกสาร</legend>
                @foreach ($M::TYPES as $key => $label)
                    <label class="pick"><input type="radio" name="type" value="{{ $key }}" required @checked(old('type') === $key) @disabled(in_array($key, $used, true))>
                        <span>{{ $label }}@if (in_array($key, $used, true))<small>เดือนนี้ขอแล้ว</small>@endif</span></label>
                @endforeach
            </fieldset>
            <label for="purpose">วัตถุประสงค์</label>
            <select id="purpose" name="purpose" required><option value="">— เลือก —</option>@foreach ($M::PURPOSES as $key => $label)<option value="{{ $key }}" @selected(old('purpose') === $key)>{{ $label }}</option>@endforeach</select>
            <label for="purpose_note">รายละเอียด (ถ้าเลือก "อื่น ๆ" ต้องกรอก)</label>
            <input id="purpose_note" name="purpose_note" maxlength="255" value="{{ old('purpose_note') }}">
            <div class="two">
                <div><label for="copies">จำนวนฉบับ</label><input id="copies" type="number" name="copies" min="1" max="5" value="{{ old('copies', 1) }}" required></div>
                <div><label for="language">ภาษา</label><select id="language" name="language" required>@foreach ($M::LANGUAGES as $key => $label)<option value="{{ $key }}" @selected(old('language', 'th') === $key)>{{ $label }}</option>@endforeach</select></div>
            </div>
            <label for="agency">หน่วยงานที่จะนำไปยื่น (ไม่บังคับ)</label>
            <input id="agency" name="agency" maxlength="255" value="{{ old('agency') }}">
            <button>ส่งคำขอ</button>
            <p class="muted" style="margin-top:8px">ขอได้เดือนละ 1 ครั้งต่อชนิด · ฝ่ายบุคคลดำเนินการภายใน {{ $M::DUE_WORKING_DAYS }} วันทำการ และส่งเอกสารตัวจริงไปที่หน่วยงานของคุณ · ยกเลิกได้จนกว่าฝ่ายบุคคลรับคำขอ</p>
        </section>
    </form>
@endsection
