{{-- ป้ายสถานะคำขอ + ลำดับที่รออยู่ --}}
@php($labels = \App\Models\LeaveRequest::STATUSES)
<span class="badge {{ $r->status }}">{{ $r->awaitsSecond() ? 'รออนุมัติลำดับ 2' : ($r->status === 'pending' && $r->secondLevel() ? 'รออนุมัติลำดับ 1' : ($labels[$r->status] ?? $r->status)) }}</span>
