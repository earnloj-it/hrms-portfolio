@extends('liff.layout')
@section('title', 'ประวัติคำขอ')
@section('back', route('liff.me'))
@section('backLabel', 'ข้อมูลของฉัน')
@section('content')
    @include('liff.partials.metabs')
    @php($by = fn ($r) => $r->decided_by_name ? ' · โดย '.$r->decided_by_name : '')
    @php($none = array_keys(array_filter(['ใบลา' => $leaves->isEmpty(), 'ใบบันทึกเวลา' => $adjustments->isEmpty(), 'คำขอ OT' => $ots->isEmpty(), 'ใบเตือน' => $warnings->isEmpty()])))

    @if ($leaves->isNotEmpty())
    <section>
        <h2>ใบลา <small>12 เดือนล่าสุด</small></h2>
        @foreach ($leaves as $r)
            <div class="row">
                <div>{{ $r->leaveType?->name }} <span class="muted">{{ $num($r->days) }}</span><br>
                    <span class="muted">{{ $range($r->start_date, $r->end_date) }}{{ $by($r) }}</span>
                    @if ($r->decision_note)<br><span class="muted">เหตุผล: {{ $r->decision_note }}</span>@endif
                    @include('liff.partials.cancel', ['kind' => 'leave'])
                </div>
                <b>@include('liff.partials.status')</b>
            </div>
        @endforeach
    </section>
    @endif

    @if ($adjustments->isNotEmpty())
    <section>
        <h2>ใบบันทึกเวลา</h2>
        @foreach ($adjustments as $r)
            <div class="row">
                <div>{{ $thai($r->work_date) }} · {{ \App\Models\TimeAdjustment::DIRECTIONS[$r->direction] ?? '' }} {{ substr($r->punch_time, 0, 5) }}<br>
                    <span class="muted">{{ $r->reason }}{{ $by($r) }}</span>
                    @include('liff.partials.cancel', ['kind' => 'adjust'])
                </div>
                <b>@include('liff.partials.status')</b>
            </div>
        @endforeach
    </section>
    @endif

    @if ($ots->isNotEmpty())
    <section>
        <h2>คำขอ OT</h2>
        @foreach ($ots as $r)
            <div class="row">
                <div>{{ $thai($r->work_date) }} · {{ substr($r->start_time, 0, 5) }}–{{ substr($r->end_time, 0, 5) }}<br>
                    <span class="muted">{{ $r->reason }}{{ $by($r) }}</span>
                    @include('liff.partials.cancel', ['kind' => 'ot'])
                </div>
                <b>@include('liff.partials.status')</b>
            </div>
        @endforeach
    </section>
    @endif

    @if ($warnings->isNotEmpty())
    <section>
        <h2>ใบเตือน</h2>
        @foreach ($warnings as $w)
            <div class="row">
                <span>{{ \App\Models\WarningLetter::CATEGORIES[$w->category] ?? $w->category }}@if ($w->sequence) ครั้งที่ {{ $w->sequence }}@endif</span>
                <b>{{ $w->issued_date ? $thai($w->issued_date, 'D MMM') : '' }}</b>
            </div>
        @endforeach
    </section>
    @endif

    @if ($none)<section><p class="muted">ไม่มีรายการ: {{ implode(' · ', $none) }}</p></section>@endif
@endsection
