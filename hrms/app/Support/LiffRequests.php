<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\LeaveOpeningBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OtRequest;
use App\Models\TimeAdjustment;
use App\Services\AttendanceProcessor;
use App\Services\LeaveService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** คำขอ 3 แบบที่พนักงานยื่น/อนุมัติใน LINE — ที่เดียวที่รู้ว่าแบบไหนคือ model ไหน และต้องคำนวณอะไรใหม่หลังสถานะเปลี่ยน */
class LiffRequests
{
    public const KINDS = [
        'leave' => ['label' => 'ใบลา', 'model' => LeaveRequest::class],
        'adjust' => ['label' => 'ใบบันทึกเวลา', 'model' => TimeAdjustment::class],
        'ot' => ['label' => 'คำขอ OT', 'model' => OtRequest::class],
    ];

    public static function find(string $kind, int $id): Model
    {
        abort_unless(isset(self::KINDS[$kind]), 404);

        return self::KINDS[$kind]['model']::findOrFail($id);
    }

    /** หลังอนุมัติ/ไม่อนุมัติ/ยกเลิก — เหมือนที่หน้างานค้างบนเว็บทำ */
    public static function afterChange(Model $request): void
    {
        match (true) {
            $request instanceof LeaveRequest => app(LeaveService::class)->reprocess($request),
            $request instanceof TimeAdjustment => $request->syncPunch(),
            $request instanceof OtRequest => app(AttendanceProcessor::class)->processRange($request->work_date, $request->work_date, collect([$request->employee])),
        };
    }

    /** @return Collection<int, array{kind: string, request: Model, stage: int}> คำขอที่รอพนักงานคนนี้อนุมัติ เก่าสุดก่อน */
    public static function awaiting(Employee $approver): Collection
    {
        return collect(self::KINDS)->flatMap(fn (array $kind, string $key) => $kind['model']::awaitingEmployee($approver)
            ->with('employee.position')->get()
            // hr = ลำดับ 2 ของหัวหน้าฝ่ายบุคคล → แสดงในหน้า "งาน HR" แยกจากงานของหัวหน้าทีม
            ->map(function (Model $request) use ($key, $approver) {
                $stage = $request->stageFor($approver);

                return ['kind' => $key, 'request' => $request, 'stage' => $stage, 'hr' => $stage === 2 && ! $request->secondDirectorId()];
            })
            ->filter(fn (array $row) => $row['stage'] !== null))
            ->sortBy(fn (array $row) => $row['request']->created_at)->values();
    }

    /**
     * วันลาที่นับตาม HR.009 ข้อ 3 (เกณฑ์ 16/21/26 วัน) และลากิจไม่รับค่าจ้าง (เพดาน 5 วัน) ของปีนั้น — สูตรเดียวกับ BonusService::rows
     *
     * @return array{leave: float, unpaid: float}
     */
    public static function bonusLeaveDays(Employee $employee, int $year): array
    {
        $requests = LeaveRequest::where('employee_id', $employee->id)->where('status', 'approved')->whereYear('start_date', $year)
            ->where('exclude_from_bonus', false)->get(['leave_type_id', 'days']);
        $opening = LeaveOpeningBalance::where('employee_id', $employee->id)->where('year', $year)->get(['leave_type_id', 'used']);
        $sum = fn (array $typeIds) => (float) $requests->whereIn('leave_type_id', $typeIds)->sum('days') + (float) $opening->whereIn('leave_type_id', $typeIds)->sum('used');

        return [
            'leave' => $sum(LeaveType::where('counts_for_bonus', true)->pluck('id')->all()),
            'unpaid' => $sum(LeaveType::whereIn('code', config('hr.unpaid_personal_codes'))->pluck('id')->all()),
        ];
    }
}
