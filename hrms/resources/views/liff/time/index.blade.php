@extends('liff.layout')
@section('title', 'แจ้งเวลา')
@section('content')
    <nav class="tiles" aria-label="แจ้งเวลา">
        <a class="tile" href="{{ route('liff.adjust') }}"><svg class="ic" aria-hidden="true"><use href="#i-edit"/></svg>ใบบันทึกเวลา<small>ลืมสแกน เครื่องไม่อ่าน งานนอกสถานที่</small></a>
        <a class="tile" href="{{ route('liff.ot') }}"><svg class="ic" aria-hidden="true"><use href="#i-time"/></svg>ขอทำ OT<small>ยื่นก่อน 16:30 ของวันที่ทำ</small></a>
        <a class="tile" href="{{ route('liff.checkin') }}"><svg class="ic" aria-hidden="true"><use href="#i-pin"/></svg>ลงเวลาสำรอง<small>ใช้เมื่อไม่มีเครื่องสแกนหรือเครื่องเสีย</small></a>    </nav>

    @if ($adjustments->isNotEmpty())
    <section>
        <h2>ใบบันทึกเวลา <small>45 วันล่าสุด</small></h2>
        @foreach ($adjustments as $r)
            <div class="row">
                <div>{{ $thai($r->work_date) }} · {{ \App\Models\TimeAdjustment::DIRECTIONS[$r->direction] ?? '' }} {{ substr($r->punch_time, 0, 5) }}<br>
                    <span class="muted">{{ $r->reason }}</span>
                    @if ($r->decision_note)<br><span class="muted">เหตุผล: {{ $r->decision_note }}</span>@endif
                    @include('liff.partials.cancel', ['kind' => 'adjust'])
                </div>
                <b>@include('liff.partials.status')</b>
            </div>
        @endforeach
    </section>
    @endif

    @if ($ots->isNotEmpty())
    <section>
        <h2>คำขอ OT <small>45 วันล่าสุด</small></h2>
        @foreach ($ots as $r)
            <div class="row">
                <div>{{ $thai($r->work_date) }} · {{ substr($r->start_time, 0, 5) }}–{{ substr($r->end_time, 0, 5) }}
                    <span class="muted">{{ round($r->requested_minutes / 60, 1) }} ชม.</span><br>
                    <span class="muted">{{ $r->reason }}</span>
                    @if ($r->decision_note)<br><span class="muted">เหตุผล: {{ $r->decision_note }}</span>@endif
                    @include('liff.partials.cancel', ['kind' => 'ot'])
                    @if ($r->status === 'consent')
                        <form method="post" action="{{ route('liff.ot.consent', $r) }}" class="acts">@csrf
                            <button class="danger" name="agree" value="0">ไม่ยินยอม</button>
                            <button class="ok" name="agree" value="1">ยินยอม</button>
                        </form>
                    @endif
                </div>
                <b>@include('liff.partials.status')</b>
            </div>
        @endforeach
    </section>
    @endif

    @if ($adjustments->isEmpty() || $ots->isEmpty())
        <section><p class="muted">45 วันล่าสุดยังไม่มี{{ implode('และ', array_keys(array_filter(['ใบบันทึกเวลา' => $adjustments->isEmpty(), 'คำขอ OT' => $ots->isEmpty()]))) }}</p></section>
    @endif
@endsection
