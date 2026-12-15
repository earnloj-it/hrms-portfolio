@extends('liff.layout')
@section('title', 'ลางาน')
@section('content')
    <a class="btn" style="margin-top:0" href="{{ route('liff.leave.new') }}">ยื่นใบลา</a>

    <section>
        <h2>ใบลาของฉัน <small>ปี {{ now()->year + 543 }}</small></h2>
        @forelse ($requests as $r)
            <div class="row">
                <div>
                    {{ $r->leaveType?->name }} <span class="muted">{{ $num($r->days) }}@if ($r->day_part !== 'full') · {{ \App\Models\LeaveRequest::DAY_PARTS[$r->day_part] ?? '' }}@endif</span><br>
                    <span class="muted">{{ $range($r->start_date, $r->end_date) }}</span>
                    @if ($r->leave_reason_id)<br><span class="muted">สาเหตุ: {{ $r->reason }}</span>@endif
                    @if ($r->substitute)<br><span class="muted">ผู้ปฏิบัติงานแทน: {{ $r->substitute->full_name }}</span>@endif
                    @if ($r->decision_note)<br><span class="muted">เหตุผล: {{ $r->decision_note }}</span>@endif
                    @if (! $r->attachment_path && in_array($r->status, ['pending', 'approved'], true) && ! $r->isManagedElsewhere())
                        <form method="post" action="{{ route('liff.leave.attach', $r) }}" enctype="multipart/form-data">
                            @csrf
                            <label class="attach">แนบหลักฐาน<input type="file" name="attachment" accept="image/*,application/pdf" required onchange="this.form.submit()"></label>
                        </form>
                    @endif
                    @include('liff.partials.cancel', ['kind' => 'leave'])
                </div>
                <b>@include('liff.partials.status')</b>
            </div>
        @empty
            <p class="muted">ยังไม่มีใบลาในปีนี้</p>
        @endforelse
    </section>
@endsection
