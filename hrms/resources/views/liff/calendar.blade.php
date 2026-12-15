@extends('liff.layout')
@section('title', 'ปฏิทินเวลาทำงาน')
@section('back', route('liff.me'))
@section('backLabel', 'ข้อมูลของฉัน')
@section('content')
    @include('liff.partials.metabs')
    @php
        $statuses = \App\Models\AttendanceDay::STATUSES;
        $url = fn (array $query) => route('liff.calendar', $query);
        $m = $month->format('Y-m');
    @endphp
    <section>
        <div class="row" style="align-items:center;padding-bottom:10px">
            <a href="{{ $url(['month' => $month->subMonth()->format('Y-m')]) }}" class="back" aria-label="เดือนก่อน"><svg class="ic" aria-hidden="true"><use href="#i-back"/></svg>ก่อนหน้า</a>
            <b>{{ $month->locale('th')->isoFormat('MMMM') }} {{ $month->year + 543 }}</b>
            <a href="{{ $url(['month' => $month->addMonth()->format('Y-m')]) }}" class="back next" aria-label="เดือนถัดไป">ถัดไป<svg class="ic" aria-hidden="true"><use href="#i-go"/></svg></a>
        </div>
        <div class="cal">
            @foreach (['จ', 'อ', 'พ', 'พฤ', 'ศ', 'ส', 'อา'] as $name)<span>{{ $name }}</span>@endforeach
            @for ($i = 1; $i < $month->dayOfWeekIso; $i++)<i class="none"></i>@endfor
            @for ($date = $month; $date->month === $month->month; $date = $date->addDay())
                @php($day = $days->get($date->toDateString()))
                <a class="{{ $day?->status }}" href="{{ $url(['month' => $m, 'day' => $date->toDateString()]) }}#day"
                   @if ($detail && $detail['date']->isSameDay($date)) aria-current="date" @endif
                   aria-label="{{ $date->day }} {{ $day ? ($statuses[$day->status] ?? '') : 'ไม่มีข้อมูล' }}">{{ $date->day }}</a>
            @endfor
        </div>
        <div class="legend">
            <span><i style="background:var(--ok-pale)"></i>มาปกติ</span><span><i style="background:var(--warn-pale)"></i>สาย / สแกนไม่ครบ</span>
            <span><i style="background:var(--bad-pale)"></i>ขาดงาน</span><span><i style="background:#e2ecfb"></i>ลา</span><span><i style="background:var(--soft)"></i>วันหยุด / ไม่มีข้อมูล</span>
        </div>
    </section>

    @if ($detail)
        @php($day = $days->get($detail['date']->toDateString()))
        <section id="day">
            <h2>{{ $thai($detail['date'], 'dddd D MMMM') }}</h2>
            <div class="row"><span>สถานะ</span><b>{{ $day ? ($statuses[$day->status] ?? $day->status) : 'ไม่มีข้อมูล' }}@if ($day?->late_minutes) · สาย {{ $day->late_minutes }} นาที@endif</b></div>
            <div class="row"><span>เวลาสแกน</span><b>{{ $detail['punches']->map(fn ($p) => $p->punched_at->format('H:i'))->implode(' · ') ?: 'ไม่มีการสแกน' }}</b></div>
            @foreach ($detail['leaves'] as $r)
                <div class="row"><span>{{ $r->leaveType?->name }}</span><b>@include('liff.partials.status')</b></div>
            @endforeach
            @foreach ($detail['adjustments'] as $r)
                <div class="row"><span>ใบบันทึกเวลา {{ substr($r->punch_time, 0, 5) }}</span><b>@include('liff.partials.status')</b></div>
            @endforeach
            @foreach ($detail['ots'] as $r)
                <div class="row"><span>OT {{ substr($r->start_time, 0, 5) }}–{{ substr($r->end_time, 0, 5) }}</span><b>@include('liff.partials.status')</b></div>
            @endforeach
            @if ($day && in_array($day->status, ['absent', 'incomplete'], true))
                <a class="btn ghost" href="{{ route('liff.adjust', ['work_date' => $detail['date']->toDateString()]) }}">ยื่นใบบันทึกเวลาของวันนี้</a>
            @endif
        </section>
    @endif
@endsection
