<?php

namespace App\Exports;

use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\User;
use App\Services\AttendanceSummary;
use Carbon\CarbonInterface;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Excel ส่งบัญชี: ชีต 1 สรุปต่อคน, ชีต 2 รายวัน (ตรวจย้อนได้) */
class AttendanceReportExport implements WithMultipleSheets
{
    public function __construct(
        private User $viewer,
        private CarbonInterface $from,
        private CarbonInterface $to,
        private ?int $departmentId = null,
        private ?int $siteId = null,
        private ?CarbonInterface $otFrom = null,
        private ?CarbonInterface $otTo = null,
    ) {}

    public function sheets(): array
    {
        $summary = app(AttendanceSummary::class)->rows($this->viewer, $this->from, $this->to, $this->departmentId, $this->siteId, $this->otFrom, $this->otTo);

        $employeeIds = Employee::withTrashed()->visibleTo($this->viewer)
            ->when($this->departmentId, fn ($q) => $q->where('department_id', $this->departmentId))
            ->when($this->siteId, fn ($q) => $q->where('site_id', $this->siteId))
            ->pluck('id');

        $daily = AttendanceDay::with(['employee.department', 'leaveType'])
            ->whereIn('employee_id', $employeeIds)
            ->whereDate('work_date', '>=', $this->from)->whereDate('work_date', '<=', $this->to)
            ->orderBy('employee_id')->orderBy('work_date')->get()
            ->map(fn (AttendanceDay $day) => [
                $day->employee?->employee_code, $day->employee?->full_name, $day->employee?->department?->name,
                $day->work_date->format('d/m/Y'), AttendanceDay::STATUSES[$day->status] ?? $day->status,
                $day->first_in?->format('H:i'), $day->last_out?->format('H:i'),
                $day->late_minutes, $day->early_leave_minutes, round($day->worked_minutes / 60, 2),
                $day->absent_days, $day->leave_days, $day->leaveType?->name, round($day->ot_minutes / 60, 2),
            ]);

        return [
            new SimpleSheet('สรุปต่อคน', array_values(AttendanceSummary::HEADINGS), $summary->map(fn ($row) => array_values($row))),
            new SimpleSheet('รายวัน', ['รหัส', 'ชื่อ-สกุล', 'หน่วยงาน', 'วันที่', 'สถานะ', 'เข้า', 'ออก', 'สาย (นาที)', 'ออกก่อน (นาที)',
                'ชม.ทำงาน', 'ขาด (วัน)', 'ลา (วัน)', 'ประเภทลา', 'OT (ชม.)'], $daily),
        ];
    }
}
