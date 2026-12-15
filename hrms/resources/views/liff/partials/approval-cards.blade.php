{{-- การ์ดคำขอที่รออนุมัติ — ใช้ทั้งหน้า "อนุมัติ" และ "งาน HR" · ต้องมี $items, $empty --}}
    @forelse ($items as $item)
        @php($r = $item['request'])
        <section>
            <h2>{{ \App\Support\LiffRequests::KINDS[$item['kind']]['label'] }} <small>อนุมัติลำดับ {{ $item['stage'] }}@if ($item['stage'] === 2 && $r->approved1_name) (ลำดับ 1: {{ $r->approved1_name }})@endif · ยื่น {{ $r->created_at->locale('th')->diffForHumans() }}</small></h2>
            <div class="row"><span>ผู้ยื่น</span><b>{{ $r->employee?->full_name }}</b></div>
            @if ($r->employee?->position)<div class="row"><span>ตำแหน่ง</span><b>{{ $r->employee->position->name }}</b></div>@endif
            @if ($item['kind'] === 'leave')
                <div class="row"><span>ประเภท</span><b>{{ $r->leaveType?->name }}</b></div>
                <div class="row"><span>วันที่</span><b>{{ $range($r->start_date, $r->end_date) }}</b></div>
                <div class="row"><span>จำนวน</span><b>{{ $num($r->days) }}@if ($r->day_part !== 'full') · {{ \App\Models\LeaveRequest::DAY_PARTS[$r->day_part] ?? '' }}@endif</b></div>
                @if ($r->substitute)<div class="row"><span>ผู้ปฏิบัติงานแทน</span><b>{{ $r->substitute->full_name }}</b></div>@endif
                @if ($r->attachment_check)<div class="row"><span>ผลตรวจเอกสารอัตโนมัติ</span><span class="pill {{ $r->attachment_check === 'ok' ? 'ok' : 'warn' }}">{{ $r->attachment_check === 'ok' ? 'ตรงประเภท' : 'ระบบไม่แน่ใจ' }}</span></div>@endif
                {{-- ข้อกำหนด 2: ผู้อนุมัติเห็นเพียงว่ามีหลักฐานหรือไม่ ไม่เปิดเอกสารสุขภาพ --}}
                <div class="row"><span>หลักฐาน</span><b class="{{ $r->attachment_path ? 'is-ok' : '' }}">{{ $r->attachment_path ? 'แนบแล้ว' : 'ไม่ได้แนบ' }}</b></div>
            @elseif ($item['kind'] === 'adjust')
                <div class="row"><span>วันที่</span><b>{{ $thai($r->work_date) }}</b></div>
                @if ($r->cause)<div class="row"><span>สาเหตุ</span><b>{{ $r->cause }} {{ \App\Models\TimeAdjustment::CAUSES[$r->cause] ?? '' }}</b></div>@endif
                @if ($r->cause === 'T02' && $r->countsAsForgot())<div class="row"><span>ผลคัดกรอง</span><span class="pill warn">เข้าข่ายลืมสแกน</span></div>@endif
                <div class="row"><span>เวลาที่ขอบันทึก</span><b>{{ \App\Models\TimeAdjustment::DIRECTIONS[$r->direction] ?? '' }} {{ substr($r->punch_time, 0, 5) }}</b></div>
                <div class="row"><span>หลักฐาน</span><b class="{{ $r->attachment_path ? 'is-ok' : '' }}">{{ $r->attachment_path ? 'แนบแล้ว' : 'ไม่ได้แนบ' }}</b></div>
            @else
                <div class="row"><span>วันที่</span><b>{{ $thai($r->work_date) }}</b></div>
                <div class="row"><span>เวลา</span><b>{{ substr($r->start_time, 0, 5) }}–{{ substr($r->end_time, 0, 5) }} ({{ round($r->requested_minutes / 60, 1) }} ชม.)</b></div>
                @if ($r->kind === \App\Models\OtRequest::DRIVER_PM)
                    {{-- OT เย็นคนขับ: PM ไซต์ไม่ใช่ผู้สั่ง — ให้เห็นผู้สั่งและเวลาสแกนจริงก่อนอนุมัติ --}}
                    @php($day = \App\Models\AttendanceDay::where('employee_id', $r->employee_id)->whereDate('work_date', $r->work_date)->first())
                    <div class="row"><span>สั่งโดย</span><b>{{ $r->requestedBy?->full_name }}</b></div>
                    <div class="row"><span>สแกนจริง</span><b>{{ $day?->first_in?->format('H:i') ?? '–' }} ถึง {{ $day?->last_out?->format('H:i') ?? '–' }}</b></div>
                @endif
            @endif
            {{-- ข้อกำหนด 2: เหตุผลของใบลาป่วยอาจมีอาการ/โรค ผู้อนุมัติไม่เห็น --}}
            @if ($r->reason && ! ($item['kind'] === 'leave' && in_array($r->leaveType?->code, config('hr.sick_leave_codes'), true)))<p class="muted" style="margin-top:8px">{{ $item['kind'] === 'ot' ? 'งานที่ทำ' : 'เหตุผล' }}: {{ $r->reason }}</p>@endif

            <form method="post" action="{{ route('liff.decide', [$item['kind'], $r->id]) }}">
                @csrf
                <label for="note{{ $item['kind'].$r->id }}">เหตุผล <span class="muted">(ต้องกรอกเมื่อไม่อนุมัติ)</span></label>
                <input id="note{{ $item['kind'].$r->id }}" type="text" name="note" maxlength="255">
                <div class="acts">
                    <button class="danger" name="approve" value="0">ไม่อนุมัติ</button>
                    <button class="ok" name="approve" value="1">อนุมัติ</button>
                </div>
            </form>
        </section>
    @empty
        <section><p class="muted">{{ $empty }}</p></section>
    @endforelse
