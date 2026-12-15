<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\OtRequest;
use App\Models\User;
use App\Support\HrRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * ค่า OT รายเดือนตามขั้นตอนของบริษัท (ทดลองใช้ 11/09/2569)
 *  - OT เช้าพนักงานขับรถ (driver_am) เหมาจ่ายวันละ DRV_AM_RATE แทนคิดตามชั่วโมง
 *  - นับ OT วันที่ 1 – สิ้นเดือน (จ่ายวันที่ 15 เดือนถัดไป) เฉพาะใบขอที่อนุมัติ × เวลาสแกนจริง
 *  - ฐานคิด = เงินเดือนจริง สูงสุดไม่เกิน 30,000 → ค่าแรง/ชม. = ฐาน ÷ 30 ÷ 8
 *  - "โอทีอั้น": เงินเดือน + OT ไม่เกิน 45,000 (ทั่วไป) / 48,000 (Draft-วิศวกร-หัวหน้างาน)
 *    หรือเพดานเฉพาะคน (จ่าย OT ไม่เกิน X บาท/เดือน) ถ้าตั้งไว้ที่หน้าพนักงาน
 * ตัวเลขเงินทั้งหมดต้องมีสิทธิ์ salary.view — ผู้เรียก (หน้า OtPayReport) ตรวจสิทธิ์
 */
class OtPayService
{
    public function __construct(private HrRules $rules) {}

    /** ตัวคูณที่จ่ายจริงของอัตรา OT (รายเดือนทำงานวันหยุด x2 ได้ค่าจ้างวันหยุดในเงินเดือนแล้ว) */
    public function multiplier(Employee $employee, float $rate): float
    {
        return $employee->employment_type === 'monthly' && abs($rate - 2.0) < 0.01
            ? (float) $this->rules->get('ot_holiday_x2_monthly')
            : $rate;
    }

    /** เพดานยอด OT ที่จ่ายได้ในเดือน (null = ไม่มีเงินเดือนในระบบ คิดเพดานกลุ่มไม่ได้) */
    public function cap(Employee $employee, ?float $salary): ?float
    {
        if ($employee->ot_cap_amount !== null) {
            return (float) $employee->ot_cap_amount;
        }
        if ($salary === null) {
            return null;
        }
        $ceiling = (float) $this->rules->get($employee->ot_cap_group === 'senior' ? 'ot_ceiling_senior' : 'ot_ceiling_general');

        return max(0.0, $ceiling - $salary);
    }

    /**
     * @param  Collection<int, OtRequest>  $requests  ใบ OT ที่อนุมัติของเดือนนั้น
     * @return array{hours: array<string, float>, salary: ?float, hourly: ?float, amount: ?float, cap: ?float, payable: ?float, cut: ?float}
     */
    public function compute(Employee $employee, Collection $requests, CarbonImmutable $monthEnd): array
    {
        $hours = array_fill_keys(AttendanceSummary::OT_RATES, 0.0);
        $weighted = $flat = 0.0;
        foreach ($requests as $request) {
            $h = (int) $request->actual_minutes / 60;
            $key = number_format((float) $request->rate, 1);
            $hours[$key] = ($hours[$key] ?? 0.0) + $h;
            if ($request->kind === OtRequest::DRIVER_AM) {
                $flat += $h > 0 ? (float) $this->rules->get('drv_am_rate', $request->work_date) : 0.0; // เหมาจ่ายต่อวัน (ประกาศ PB-2567-003)
            } else {
                $weighted += $h * $this->multiplier($employee, (float) $request->rate);
            }
        }
        $hours = array_map(fn ($h) => round($h, 2), $hours);

        $salary = $employee->salaryOn($monthEnd);
        if ($salary === null) {
            $cap = $this->cap($employee, null);

            return ['hours' => $hours, 'salary' => null, 'hourly' => null, 'amount' => null, 'cap' => $cap, 'payable' => null, 'cut' => null];
        }

        $base = min($salary, (float) $this->rules->get('ot_base_cap'));
        $hourly = $base / (int) $this->rules->get('pay_days_per_month') / (int) $this->rules->get('pay_hours_per_day');
        $amount = round($hourly * $weighted + $flat, 2);
        $cap = $this->cap($employee, $salary);
        $payable = min($amount, $cap);

        return ['hours' => $hours, 'salary' => $salary, 'hourly' => round($hourly, 2), 'amount' => $amount, 'cap' => $cap, 'payable' => $payable, 'cut' => round($amount - $payable, 2)];
    }

    /** @return Collection<int, array<string, mixed>> ทุกคนที่มี OT อนุมัติในเดือนนั้น (ตามขอบเขตข้อมูลของผู้ดู) */
    public function rows(User $viewer, int $year, int $month): Collection
    {
        $from = CarbonImmutable::create($year, $month, 1);
        $to = $from->endOfMonth()->startOfDay();

        $requests = OtRequest::where('status', 'approved')
            ->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)
            ->get()->groupBy('employee_id');

        return Employee::withTrashed()->visibleTo($viewer)->with('department')
            ->whereIn('id', $requests->keys())->get()
            ->map(fn (Employee $employee) => [
                'employee_code' => $employee->employee_code,
                'name' => $employee->full_name,
                'department' => $employee->department?->name,
                'group' => $employee->ot_cap_amount !== null ? 'เพดานเฉพาะคน' : (Employee::OT_CAP_GROUPS[$employee->ot_cap_group] ?? $employee->ot_cap_group),
            ] + $this->compute($employee, $requests->get($employee->id), $to))
            ->sortBy([['department', 'asc'], ['employee_code', 'asc']])->values();
    }
}
