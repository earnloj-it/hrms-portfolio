<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\LeaveOpeningBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Models\WarningLetter;
use App\Support\HrRules;
use Illuminate\Support\Collection;

/**
 * สรุปการหักโบนัสประจำปี ตามบันทึก HR.009.01-2569 (+ ระเบียบ 5.4.3)
 *  1) มาสาย: ใบเตือนครั้งที่ 1 / 2 / 3 → หัก 0.05 / 0.1 / 0.25 เดือน (ใช้ค่าของครั้งสูงสุด ไม่บวกสะสม), สะสมครบ 360 นาที → ไม่พิจารณา
 *  2) ใบเตือนลายลักษณ์อักษรเรื่องอื่น: เรื่องละ 15%, ครั้งที่ 2 เรื่องเดียวกันหักเพิ่มอีก 20% (รวม 35%), ครั้งที่ 3 เรื่องเดียวกัน → ไม่พิจารณา
 *  3) วันลารวม (ประเภทที่ติ๊ก "นับในเกณฑ์โบนัส"): 16–20 วัน 0.1 เดือน, 21–25 วัน 0.25, 26–30 วัน 0.5
 *  4) ลากิจไม่รับเงินเกิน 5 วัน/ปี → ไม่พิจารณา
 * ผลลัพธ์เป็น "จำนวนเดือนที่หัก" + "% ที่หัก" แยกกันตามเอกสาร — ไม่คำนวณเป็นบาท (ไม่แตะตัวเลขเงินเดือน)
 */
class BonusService
{
    public function __construct(private HrRules $rules, private LateService $late) {}

    /** @return Collection<int, array<string, mixed>> */
    public function rows(User $viewer, int $year): Collection
    {
        $employees = Employee::visibleTo($viewer)->with('department')->where('status', '!=', 'resigned')->get();
        $ids = $employees->pluck('id')->all();

        $letters = WarningLetter::counting()->where('year', $year)->whereIn('employee_id', $ids)->get()->groupBy('employee_id');
        $lateMatrix = $this->late->yearMatrix($year, $ids);

        $bonusTypeIds = LeaveType::where('counts_for_bonus', true)->pluck('id')->all();
        $unpaidPersonalIds = LeaveType::whereIn('code', config('hr.unpaid_personal_codes'))->pluck('id')->all();

        $requests = LeaveRequest::where('status', 'approved')->whereYear('start_date', $year)->whereIn('employee_id', $ids)
            ->where('exclude_from_bonus', false)->get(['employee_id', 'leave_type_id', 'days'])->groupBy('employee_id');
        $opening = LeaveOpeningBalance::where('year', $year)->whereIn('employee_id', $ids)->get(['employee_id', 'leave_type_id', 'used'])->groupBy('employee_id');

        return $employees->map(function (Employee $employee) use ($letters, $lateMatrix, $requests, $opening, $bonusTypeIds, $unpaidPersonalIds) {
            $mine = $requests->get($employee->id, collect());
            $old = $opening->get($employee->id, collect());
            $leaveDays = (float) $mine->whereIn('leave_type_id', $bonusTypeIds)->sum('days') + (float) $old->whereIn('leave_type_id', $bonusTypeIds)->sum('used');
            $unpaidDays = (float) $mine->whereIn('leave_type_id', $unpaidPersonalIds)->sum('days') + (float) $old->whereIn('leave_type_id', $unpaidPersonalIds)->sum('used');

            return [
                'employee_code' => $employee->employee_code,
                'name' => $employee->full_name,
                'department' => $employee->department?->name,
            ] + $this->evaluate(
                $letters->get($employee->id, collect()),
                $this->late->yearSummary($lateMatrix[$employee->id] ?? [])['accumulated'],
                $leaveDays,
                $unpaidDays,
            );
        })->sortBy([['department', 'asc'], ['employee_code', 'asc']])->values();
    }

    /**
     * @param  Collection<int, WarningLetter>  $letters  ใบเตือนที่มีผล (ลายลักษณ์อักษร ไม่ถูกยกเลิก) ของปีนั้น
     * @return array{late_level: int, late_minutes: int, late_months: float, misconduct_count: int, misconduct_percent: float,
     *     leave_days: float, leave_months: float, unpaid_days: float, months: float, percent: float, void: bool, notes: array<int, string>}
     */
    public function evaluate(Collection $letters, int $lateAccumulated, float $leaveDays, float $unpaidDays): array
    {
        $notes = [];
        $void = false;

        // 1) มาสาย — ระดับ = ใบเตือนครั้งสูงสุดที่มี หรือระดับจากนาทีสะสมจริง แล้วแต่อย่างไหนสูงกว่า
        $lateLevel = max((int) $letters->where('category', 'late')->max('sequence'), $this->late->level($lateAccumulated));
        $lateMonths = 0.0;
        if ($lateLevel >= WarningLetter::LATE_SERIOUS) {
            $void = true;
            $notes[] = 'มาสายสะสมครบ '.$this->rules->get('late_serious').' นาที';
        } elseif ($lateLevel >= 1) {
            $lateMonths = (float) $this->rules->get("bonus_late_{$lateLevel}");
            $notes[] = "ใบเตือนมาสายครั้งที่ {$lateLevel}";
        }

        // 2) ใบเตือนเรื่องอื่น — นับตาม "เรื่องเดียวกัน"
        $misconduct = $letters->where('category', '!=', 'late');
        $percent = 0.0;
        foreach ($misconduct->groupBy(fn (WarningLetter $letter) => $letter->subject_key) as $group) {
            $count = $group->count();
            if ($count >= (int) $this->rules->get('bonus_misconduct_void_count')) {
                $void = true;
                $notes[] = "ใบเตือนเรื่องเดียวกัน {$count} ครั้ง ({$group->first()->title})";

                continue;
            }
            // ใบแรกของเรื่องนั้น 15% · ครั้งที่ 2 เรื่องเดียวกัน "หักเพิ่มจากใบเตือนแรกอีก 20%" (รวม 35%)
            $percent += (float) $this->rules->get('bonus_misconduct_percent')
                + ($count - 1) * (float) $this->rules->get('bonus_misconduct_repeat_percent');
            $notes[] = "ใบเตือน {$group->first()->title} {$count} ครั้ง";
        }

        // 3) วันลารวม
        $leaveMonths = 0.0;
        foreach ([1, 2, 3] as $tier) {
            if ($leaveDays >= (float) $this->rules->get("bonus_leave_from_{$tier}")) {
                $leaveMonths = (float) $this->rules->get("bonus_leave_months_{$tier}");
            }
        }
        if ($leaveMonths > 0) {
            $notes[] = "วันลารวม {$leaveDays} วัน";
        }
        if ($leaveDays > (float) $this->rules->get('bonus_leave_max')) {
            $notes[] = 'วันลาเกิน '.$this->rules->get('bonus_leave_max').' วัน — เอกสารไม่ได้กำหนด ให้ผู้บริหารพิจารณา';
        }

        // 4) ลากิจไม่รับเงิน
        if ($unpaidDays > (float) $this->rules->get('bonus_unpaid_personal_max')) {
            $void = true;
            $notes[] = "ลากิจไม่รับเงิน {$unpaidDays} วัน (เกิน ".$this->rules->get('bonus_unpaid_personal_max').' วัน/ปี)';
        }

        return [
            'late_level' => $lateLevel, 'late_minutes' => $lateAccumulated, 'late_months' => $lateMonths,
            'misconduct_count' => $misconduct->count(), 'misconduct_percent' => $percent,
            'leave_days' => $leaveDays, 'leave_months' => $leaveMonths, 'unpaid_days' => $unpaidDays,
            'months' => round($lateMonths + $leaveMonths, 2), 'percent' => min(100.0, $percent),
            'void' => $void, 'notes' => $notes,
        ];
    }
}
