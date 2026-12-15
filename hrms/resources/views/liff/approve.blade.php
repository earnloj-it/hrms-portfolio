@extends('liff.layout')
@section('title', 'อนุมัติ')
@push('head')
    <style>
        dialog.sheet { width: 100%; max-width: 34rem; margin: auto auto 0; padding: 20px 16px 28px; border: 0; border-radius: 24px 24px 0 0; background: #fff; color: inherit; box-shadow: 0 -12px 30px -12px rgba(31, 29, 30, .35); }
        dialog.sheet::backdrop { background: rgba(31, 29, 30, .5); }
        dialog.sheet h2 { font-size: 1.1rem; }
    </style>
@endpush
@section('content')
    @php($statuses = \App\Models\AttendanceDay::STATUSES)
    @php($tone = ['late' => 'is-warn', 'incomplete' => 'is-warn', 'absent' => 'is-bad', 'present' => 'is-ok'])

    <nav class="tabs" aria-label="ประเภทคำขอ">
        @foreach ($tabs as $kind => $label)
            <a href="{{ route('liff.approve', ['tab' => $kind]) }}" @if ($kind === $tab) aria-current="page" @endif>{{ $label }} · {{ $counts[$kind] }}</a>
        @endforeach
    </nav>

    @if ($bulk->count() > 1)
        <section>
            <button class="ok" type="button" style="margin-top:0" onclick="document.getElementById('approveAll').showModal()">อนุมัติ OT ทั้งหมด {{ $bulk->count() }} รายการ</button>
            <p class="muted" style="margin-top:10px">รายการที่ไม่อนุมัติ ให้กดไม่อนุมัติในการ์ดของรายการนั้นก่อน@if ($bulk->count() < $items->count()) · OT เย็นของพนักงานขับรถต้องอนุมัติทีละใบ@endif</p>
        </section>
        <dialog id="approveAll" class="sheet" aria-labelledby="approveAllTitle">
            <form method="post" action="{{ route('liff.ot.approveAll') }}">
                @csrf
                <h2 id="approveAllTitle">อนุมัติ OT ทั้งหมด {{ $bulk->count() }} รายการ?</h2>
                <p class="muted" style="margin-bottom:12px">รวม {{ round($bulk->sum('requested_minutes') / 60, 1) }} ชั่วโมง</p>
                @foreach ($bulk as $ot)
                    <input type="hidden" name="ids[]" value="{{ $ot->id }}">
                    <div class="row"><span>{{ $ot->employee?->full_name }} <span class="muted">{{ $thai($ot->work_date) }}</span></span><b>{{ substr($ot->start_time, 0, 5) }}–{{ substr($ot->end_time, 0, 5) }}</b></div>
                @endforeach
                <div class="acts">
                    <button class="ghost" type="button" onclick="this.closest('dialog').close()">ยกเลิก</button>
                    <button class="ok">ยืนยันอนุมัติ</button>
                </div>
            </form>
        </dialog>
    @endif

    @include('liff.partials.approval-cards', ['empty' => 'ไม่มี'.\App\Support\LiffRequests::KINDS[$tab]['label'].($tab === 'ot' ? ' ' : '').'รอคุณอนุมัติ'])

    {{-- ปุ่มสร้าง/สั่ง OT อยู่เฉพาะแท็บ OT --}}
    @if ($tab === 'ot' && $purchasing)
        <a class="btn ghost" style="margin-top:0" href="{{ route('liff.ot.emergency') }}">สั่ง OT พนักงานขับรถ</a>
    @elseif ($tab === 'ot' && $team->isNotEmpty())
        <a class="btn ghost" style="margin-top:0" href="{{ route('liff.ot.emergency') }}">สร้างคำขอ OT ฉุกเฉินให้ลูกทีม</a>
    @endif

    <section>
        <h2>สถานะทีมวันนี้ <small>{{ $team->count() }} คน</small></h2>
        @forelse ($team as $member)
            @php($day = $today->get($member->id))
            <div class="row">
                <span>{{ $member->full_name }} <span class="muted">{{ $day?->first_in?->format('H:i') ?? '–' }} ถึง {{ $day?->last_out?->format('H:i') ?? '–' }}</span></span>
                @if ($day)<span class="pill {{ substr($tone[$day->status] ?? '', 3) }}">{{ $statuses[$day->status] ?? $day->status }}</span>@else<span class="muted">ยังไม่มีข้อมูล</span>@endif
            </div>
        @empty
            <p class="muted">ยังไม่มีพนักงานในสายบังคับบัญชาของคุณ</p>
        @endforelse
    </section>
@endsection
