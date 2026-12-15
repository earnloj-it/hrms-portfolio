<?php

namespace App\Services;

use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\OtRequest;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** สรุปเวลาต่อคนในช่วงวันที่ — ใช้ทั้งหน้ารายงาน, Excel ส่งบัญชี และ (ภายหลัง) ตัวคำนวณเงินเดือน */
class AttendanceSummary
{
    public const OT_RATES = ['1.0', '1.5', '2.0', '3.0'];

    public function __construct(private LateService $late) {}

    /**
     * $from–$to = รอบเวลา (สาย/ลา/ขาด) ปกติคือรอบตัดยอด 26–25
     * $otFrom–$otTo = ช่วงนับ OT (1 – สิ้นเดือน) — ไม่ส่ง = ใช้ช่วงเดียวกับรอบเวลา
     *
     * @return Collection<int, array<string, mixed>> เรียงตามหน่วยงาน → รหัสพนักงาน
     */
    public function rows(User $viewer, CarbonInterface $from, CarbonInterface $to, ?int $departmentId = null, ?int $siteId = null, ?CarbonInterface $otFrom = null, ?CarbonInterface $otTo = null): Collection
    {
        $otFrom ??= $from;
        $otTo ??= $to;

        $employees = Employee::withTrashed()->visibleTo($viewer)
            ->with(['department', 'site'])
            ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId))
            ->when($siteId, fn ($q) => $q->where('site_id', $siteId))
            // คนที่ยังทำงานอยู่ช่วงใดช่วงหนึ่งของงวด
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $from))
            ->where(fn ($q) => $q->whereNull('start_date')->orWhereDate('start_date', '<=', $to))
            ->get();

        $days = AttendanceDay::whereIn('employee_id', $employees->pluck('id'))
            ->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)
            ->get()->groupBy('employee_id');

        $leaveTypes = LeaveType::all()->keyBy('id');

        $ot = OtRequest::whereIn('employee_id', $employees->pluck('id'))->where('status', 'approved')
            ->whereDate('work_date', '>=', $otFrom)->whereDate('work_date', '<=', $otTo)
            ->get()->groupBy('employee_id');

        return $employees->map(function (Employee $employee) use ($days, $ot, $leaveTypes) {
            $rows = $days->get($employee->id, collect());
            $workdays = $rows->where('day_type', 'workday');
            // ไม่ได้ค่าจ้าง = ประเภทลาไม่รับค่าจ้าง หรือ ลาช่วงทดลองงานในประเภทที่ทดลองงานไม่ได้ค่าจ้าง
            $unpaidLeave = (float) $rows->filter(fn (AttendanceDay $day) => $day->leave_days > 0
                && ! $leaveTypes->get($day->leave_type_id)?->isPaidFor($employee, $day->work_date))->sum('leave_days');
            $lateMinutes = (int) $rows->sum('late_minutes');

            $row = [
                'employee_code' => $employee->employee_code,
                'name' => $employee->full_name,
                'department' => $employee->department?->name,
                'site' => $employee->site?->name,
                'employment_type' => Employee::TYPES[$employee->employment_type] ?? $employee->employment_type,
                'workdays' => $workdays->count(),
                'present_days' => $workdays->whereIn('status', ['present', 'late'])->count(),
                'late_count' => $rows->where('late_minutes', '>', 0)->count(),
                'late_minutes' => $lateMinutes,
                'late_excess_minutes' => $this->late->excess($lateMinutes),
                'early_minutes' => (int) $rows->sum('early_leave_minutes'),
                'incomplete_count' => $rows->where('status', 'incomplete')->count(),
                'absent_days' => (float) $rows->sum('absent_days'),
                'leave_paid_days' => (float) $rows->sum('leave_days') - $unpaidLeave,
                'leave_unpaid_days' => $unpaidLeave,
                'worked_hours' => round($rows->sum('worked_minutes') / 60, 2),
            ];
            foreach (self::OT_RATES as $rate) {
                $minutes = $ot->get($employee->id, collect())->filter(fn ($r) => number_format($r->rate, 1) === $rate)->sum('actual_minutes');
                $row['ot_'.$rate] = round($minutes / 60, 2);
            }

            return $row;
        })->sortBy([['department', 'asc'], ['employee_code', 'asc']])->values();
    }

    public const HEADINGS = [
        'employee_code' => 'รหัส', 'name' => 'ชื่อ-สกุล', 'department' => 'หน่วยงาน', 'site' => 'ไซต์งาน', 'employment_type' => 'ประเภท',
        'workdays' => 'วันทำงาน', 'present_days' => 'มาทำงาน (วัน)', 'late_count' => 'สาย (ครั้ง)', 'late_minutes' => 'สาย (นาที)',
        'late_excess_minutes' => 'สายเกินอนุโลม (นาที)',
        'early_minutes' => 'ออกก่อน (นาที)', 'incomplete_count' => 'สแกนไม่ครบ (ครั้ง)', 'absent_days' => 'ขาดงาน (วัน)',
        'leave_paid_days' => 'ลาได้ค่าจ้าง (วัน)', 'leave_unpaid_days' => 'ลาไม่รับค่าจ้าง (วัน)', 'worked_hours' => 'ชม.ทำงานจริง',
        'ot_1.0' => 'OT x1 (ชม.)', 'ot_1.5' => 'OT x1.5 (ชม.)', 'ot_2.0' => 'OT x2 (ชม.)', 'ot_3.0' => 'OT x3 (ชม.)',
    ];
}
