<?php

namespace App\Services;

use App\Models\AttendanceCycleSummary;
use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\WarningLetter;
use App\Support\HrRules;
use Carbon\CarbonImmutable;

/**
 * กฎมาสาย (ระเบียบข้อ 5 + บันทึก HR.008.01-2569 + ขั้นตอนทำเงินเดือน ข้อ 4.2)
 *  - แต่ละรอบ (26–25) อนุโลมสายรวม 30 นาที; นาทีที่ 31 เป็นต้นไป = "ส่วนเกิน"
 *  - ส่วนเกินหักเงินตามจริง: เงินเดือน ÷ 30 ÷ 8 ÷ 60 × นาที ปัดเป็นบาท (12.5 → 13)
 *  - ส่วนเกินสะสมทั้งปี ครบ 90 / 180 / 270 นาที → ใบเตือนครั้งที่ 1 / 2 / 3, ครบ 360 → ผิดร้ายแรง
 */
class LateService
{
    public function __construct(private HrRules $rules) {}

    public function excess(int $lateMinutes): int
    {
        return max(0, $lateMinutes - (int) $this->rules->get('late_grace_minutes'));
    }

    /** นาทีสายรวมของรอบเดือนนั้น — ถ้ารอบนั้นมียอดยกมาจากระบบเดิม ใช้ยอดนั้น */
    public function cycleLate(Employee $employee, int $year, int $month): int
    {
        if (($carried = $this->carriedLate($employee->id, $year, $month)) !== null) {
            return $carried;
        }
        [$from, $to] = $this->rules->cycle($year, $month);

        return (int) AttendanceDay::where('employee_id', $employee->id)
            ->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)->sum('late_minutes');
    }

    /** ยอดสรุปรายรอบที่ยกมาจากระบบเดิม (LegacyHR) ของรอบนั้น — มี = ใช้แทนการรวมจากสรุปรายวัน */
    private function carriedLate(int $employeeId, int $year, int $month): ?int
    {
        $minutes = AttendanceCycleSummary::where('employee_id', $employeeId)->where('year', $year)->where('month', $month)->value('late_minutes');

        return $minutes === null ? null : (int) $minutes;
    }

    /**
     * หักเงินสายของรอบ — amount = null เมื่อไม่ใช่รายเดือนหรือยังไม่มีเงินเดือนในระบบ
     *
     * @return array{late: int, minutes: int, amount: ?float}
     */
    public function deduction(Employee $employee, int $year, int $month): array
    {
        $late = $this->cycleLate($employee, $year, $month);
        $minutes = $this->excess($late);
        [, $to] = $this->rules->cycle($year, $month);
        $salary = $employee->employment_type === 'monthly' ? $employee->salaryOn($to) : null;

        $amount = match (true) {
            ! $this->rules->get('late_deduct_pay') => 0.0,
            $salary === null => null,
            default => (float) round($this->rules->minuteRate($salary) * $minutes),
        };

        return ['late' => $late, 'minutes' => $minutes, 'amount' => $amount];
    }

    /**
     * นาทีสายรายรอบของทั้งปี
     *
     * @return array<int, array<int, int>> employee_id => [เดือน => นาทีสาย]
     */
    public function yearMatrix(int $year, ?array $employeeIds = null): array
    {
        [$from] = $this->rules->cycle($year, 1);
        [, $to] = $this->rules->cycle($year, 12);
        $matrix = [];

        AttendanceDay::where('late_minutes', '>', 0)
            ->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)
            ->when($employeeIds !== null, fn ($q) => $q->whereIn('employee_id', $employeeIds))
            ->get(['employee_id', 'work_date', 'late_minutes'])
            ->each(function (AttendanceDay $day) use (&$matrix, $year) {
                [$cycleYear, $month] = $this->rules->cycleOf($day->work_date);
                if ($cycleYear === $year) {
                    $matrix[$day->employee_id][$month] = ($matrix[$day->employee_id][$month] ?? 0) + $day->late_minutes;
                }
            });

        // รอบที่มียอดยกมาจากระบบเดิม (LegacyHR): ใช้ยอดนั้นแทนค่าที่รวมจากสรุปรายวัน
        AttendanceCycleSummary::where('year', $year)
            ->when($employeeIds !== null, fn ($q) => $q->whereIn('employee_id', $employeeIds))
            ->get(['employee_id', 'month', 'late_minutes'])
            ->each(function (AttendanceCycleSummary $summary) use (&$matrix) {
                if ($summary->late_minutes > 0) {
                    $matrix[$summary->employee_id][$summary->month] = (int) $summary->late_minutes;
                } else {
                    unset($matrix[$summary->employee_id][$summary->month]);
                }
            });

        return array_filter($matrix);
    }

    /**
     * @param  array<int, int>  $months  เดือน => นาทีสาย
     * @return array{late: array<int, int>, excess: array<int, int>, accumulated: int, level: int}
     */
    public function yearSummary(array $months): array
    {
        $excess = [];
        foreach ($months as $month => $late) {
            $excess[$month] = $this->excess($late);
        }
        $accumulated = array_sum($excess);

        return ['late' => $months, 'excess' => $excess, 'accumulated' => $accumulated, 'level' => $this->level($accumulated)];
    }

    /** @return array<int, int> ลำดับใบเตือน => นาทีสะสม (4 = ผิดร้ายแรง) */
    public function thresholds(): array
    {
        return [
            1 => (int) $this->rules->get('late_warning_1'),
            2 => (int) $this->rules->get('late_warning_2'),
            3 => (int) $this->rules->get('late_warning_3'),
            WarningLetter::LATE_SERIOUS => (int) $this->rules->get('late_serious'),
        ];
    }

    /** ระดับที่ถึงแล้ว: 0 = ยังไม่ถึงเกณฑ์, 1–3 = ใบเตือน, 4 = ผิดร้ายแรง */
    public function level(int $accumulated): int
    {
        $level = 0;
        foreach ($this->thresholds() as $sequence => $minutes) {
            if ($minutes > 0 && $accumulated >= $minutes) {
                $level = $sequence;
            }
        }

        return $level;
    }

    /**
     * เสนอใบเตือนมาสายที่ถึงเกณฑ์แล้วแต่ยังไม่มีในระบบ (สถานะ "รอออก" ให้ HR ตรวจแล้วออกจริง)
     * ใบที่ HR ยกเลิกไปแล้วจะไม่ถูกเสนอซ้ำ
     *
     * @return int จำนวนใบที่สร้างใหม่
     */
    public function syncWarnings(int $year): int
    {
        $created = 0;
        $thresholds = $this->thresholds();

        foreach ($this->yearMatrix($year) as $employeeId => $months) {
            $summary = $this->yearSummary($months);
            $existing = WarningLetter::where('employee_id', $employeeId)->where('year', $year)->where('category', 'late')->pluck('sequence')->all();

            for ($sequence = 1; $sequence <= $summary['level']; $sequence++) {
                if (in_array($sequence, $existing)) {
                    continue;
                }
                WarningLetter::create([
                    'employee_id' => $employeeId, 'year' => $year, 'category' => 'late', 'sequence' => $sequence,
                    'late_minutes' => $summary['accumulated'], 'is_auto' => true, 'status' => 'pending',
                    'detail' => 'เวลาสายสะสมปี '.($year + 543)." (ส่วนที่เกินอนุโลมรายเดือน) รวม {$summary['accumulated']} นาที ถึงเกณฑ์ {$thresholds[$sequence]} นาที — ระบบเสนอเมื่อ ".CarbonImmutable::today()->format('d/m/Y'),
                ]);
                $created++;
            }
        }

        return $created;
    }
}
