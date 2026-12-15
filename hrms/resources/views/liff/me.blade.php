@extends('liff.layout')
@section('title', 'ข้อมูลของฉัน')
@section('content')
    @include('liff.partials.metabs')
    @php
        $statuses = \App\Models\AttendanceDay::STATUSES;
        $tone = ['late' => 'is-warn', 'incomplete' => 'is-warn', 'absent' => 'is-bad', 'present' => 'is-ok'];
        $serious = $late['thresholds'][\App\Models\WarningLetter::LATE_SERIOUS];
        $leaveMax = max(end($bonus['tiers']) * 1.15, $bonus['leave'], 1);
    @endphp
    <section>
        <h2>{{ $employee->full_name }}</h2>
        <p class="muted">รหัส {{ $employee->employee_code }}@if ($employee->department) · {{ $employee->department->name }}@endif @if ($employee->position) · {{ $employee->position->name }}@endif</p>
    </section>

    <section>
        <h2>แฟ้มประวัติและภาษี</h2>
        <a class="row" href="{{ route('liff.profile') }}"><span>แบบฟอร์มประวัติพนักงาน</span><span class="muted">กรอก / แก้ไข ›</span></a>
        <a class="row" href="{{ route('liff.tax') }}"><span>ข้อมูลลดหย่อนภาษีปี {{ now()->year + 543 }}</span><span class="muted">แจ้ง / ยืนยัน ›</span></a>
        <a class="row" href="{{ route('liff.documents') }}"><span>ขอเอกสาร (หนังสือรับรอง / สำเนาข้อมูล)</span><span class="muted">ยื่น / ติดตาม ›</span></a>
    </section>

    <section>
        <h2>สิทธิลาคงเหลือ <small>ปี {{ now()->year + 543 }}</small></h2>
        @forelse ($balances as $b)
            @if ($b['other'] && ! ($other ?? false))
                @php
                    $other = true;
                @endphp
                <div class="row"><span class="muted">ลาอื่นๆ</span></div>
            @endif
            <div class="row">
                <div>
                    {{ $b['name'] }}
                    <div class="track" aria-hidden="true"><i style="width:{{ min(100, ($b['used'] + $b['pending']) / $b['entitlement'] * 100) }}%"></i></div>
                    <span class="muted">ใช้ไป {{ $num($b['used']) }} จาก {{ $num($b['entitlement']) }}@if ($b['pending'] > 0) · รออนุมัติ {{ $num($b['pending']) }}@endif</span>
                </div>
                <b>เหลือ {{ $num($b['remaining']) }}</b>
            </div>
        @empty
            <p class="muted">ยังไม่มีสิทธิลาในระบบ</p>
        @endforelse
    </section>

    <section>
        <h2>มาสาย</h2>
        <div class="row">
            <span>รอบเดือนนี้ <span class="muted">(อนุโลมรอบละ {{ $late['grace'] }} นาที)</span></span>
            <b class="{{ $late['over'] ? 'is-warn' : '' }}">{{ $late['minutes'] }} นาที</b>
        </div>
        <div class="row"><span>ส่วนที่เกินอนุโลมรอบนี้</span><b class="{{ $late['over'] ? 'is-warn' : 'is-ok' }}">{{ $late['over'] }} นาที</b></div>
        <div class="row">
            <div>
                ส่วนเกินสะสมทั้งปี
                <div class="track" aria-hidden="true">
                    <i style="width:{{ min(100, $late['year'] / max(1, $serious) * 100) }}%"></i>
                    @foreach ($late['thresholds'] as $minutes)<u style="left:{{ min(100, $minutes / max(1, $serious) * 100) }}%"></u>@endforeach
                </div>
                <span class="muted">เกณฑ์ใบเตือน {{ implode(' · ', $late['thresholds']) }} นาที@if ($late['toNext'] !== null) · อีก {{ $late['toNext'] }} นาทีถึงเกณฑ์ถัดไป@endif</span>
            </div>
            <b class="{{ $late['level'] ? 'is-bad' : '' }}">{{ $late['year'] }} นาที</b>
        </div>
    </section>

    <section>
        <h2>ลืมลงเวลา</h2>
        <div class="row"><span>เดือนนี้</span><b class="{{ $forgot['month'] ? 'is-warn' : 'is-ok' }}">{{ $forgot['month'] }} ครั้ง</b></div>
        <div class="row"><span>ทั้งปี {{ now()->year + 543 }}</span><b class="{{ $forgot['year'] ? 'is-warn' : 'is-ok' }}">{{ $forgot['year'] }} ครั้ง</b></div>
    </section>

    <section>
        <h2>รายการหัก @if ($slip)<small>สลิป {{ $slip->month }}/{{ $slip->year + 543 }}</small>@endif</h2>
        @if ($slip)
            @forelse ($deductions as $line)
                <div class="row"><span>{{ $line['name'] }}@if ($line['note'])<br><span class="muted">{{ $line['note'] }}</span>@endif</span><b>{{ number_format($line['amount'], 2) }}</b></div>
            @empty
                <p class="muted">สลิปเดือนนี้ไม่มีรายการหัก</p>
            @endforelse
            @if ($deductions)<div class="row"><span>รวมรายการหัก</span><b>{{ number_format($slip->deduction, 2) }}</b></div>@endif
        @else
            <div class="row"><span>ภาษีเงินได้บุคคลธรรมดา</span><span class="muted">คิดตอนออกสลิป</span></div>
            @foreach ($deductionPlan as $line)
                <div class="row"><span>{{ $line['name'] }}</span><span class="muted">{{ $line['amount'] !== null ? number_format($line['amount'], 2).' ต่อเดือน' : 'คิดตอนออกสลิป' }}</span></div>
            @endforeach
            <div class="row"><span>อื่นๆ <span class="muted">(เช่น กองทุน กยศ.)</span></span><span class="muted">คิดตอนออกสลิป</span></div>
        @endif
    </section>

    <section>
        <h2>วันลาและการขาดงาน <small>ปี {{ now()->year + 543 }}</small></h2>
        <div class="row">
            <div>
                วันลารวมที่นับตามเกณฑ์โบนัส
                <div class="track" aria-hidden="true">
                    <i style="width:{{ min(100, $bonus['leave'] / $leaveMax * 100) }}%"></i>
                    @foreach ($bonus['tiers'] as $tier)<u style="left:{{ min(100, $tier / $leaveMax * 100) }}%"></u>@endforeach
                </div>
                <span class="muted">เกณฑ์ {{ implode(' / ', array_map(fn ($t) => (int) $t, $bonus['tiers'])) }} วัน</span>
            </div>
            <b class="{{ $bonus['leave'] >= $bonus['tiers'][0] ? 'is-warn' : '' }}">{{ $num($bonus['leave']) }}</b>
        </div>
        <div class="row">
            <span>ลาไม่รับค่าจ้าง <span class="muted">(เพดาน {{ (int) $bonus['unpaidMax'] }} วัน)</span></span>
            <b class="{{ $bonus['unpaid'] > $bonus['unpaidMax'] ? 'is-bad' : '' }}">{{ $num($bonus['unpaid']) }}</b>
        </div>
        <div class="row"><span>ขาดงาน</span><b class="{{ $absentDays > 0 ? 'is-bad' : 'is-ok' }}">{{ $num($absentDays) }}</b></div>
        <div class="row"><span>ใบเตือนที่ออกแล้ว</span><b class="{{ $warnings->count() ? 'is-bad' : 'is-ok' }}">{{ $warnings->count() }} ใบ</b></div>
    </section>

    <section>
        <h2>เวลาทำงาน 7 วันล่าสุด</h2>
        @forelse ($days as $day)
            <div class="row">
                <span>{{ $thai($day->work_date) }}
                    <span class="muted">{{ $day->first_in?->format('H:i') ?? '–' }} ถึง {{ $day->last_out?->format('H:i') ?? '–' }}</span></span>
                <span class="pill {{ substr($tone[$day->status] ?? '', 3) }}">{{ $statuses[$day->status] ?? $day->status }}@if ($day->late_minutes) {{ $day->late_minutes }} นาที@endif</span>
            </div>
        @empty
            <p class="muted">ยังไม่มีข้อมูลเวลาของ 7 วันล่าสุด</p>
        @endforelse
        <p class="muted" style="margin-top:8px">เวลาไม่ครบ ยื่น<a href="{{ route('liff.adjust') }}">ใบบันทึกเวลา</a>ได้ภายใน 2 วันทำงาน</p>
    </section>
@endsection
