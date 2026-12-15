<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeePayItem;
use App\Models\LeaveRequest;
use App\Models\OtRequest;
use App\Models\Payslip;
use App\Models\User;
use App\Support\Deductions;
use App\Support\HrRules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ทำเงินเดือนรุ่นแรก: สลิปของ 1 คน 1 เดือน (ผู้เรียกต้องตรวจสิทธิ์ salary.view เอง)
 *
 *  รายรับ  เงินเดือน (เข้า/ออกกลางเดือน คิดตามวัน ÷ 30) · รายการรับประจำ · ค่า OT (ใบที่อนุมัติของเดือนนั้น — OtPayService)
 *  รายหัก  เฉพาะรายการที่ "ติ๊ก" ให้คนนั้น (App\Support\Deductions — ตามแผ่นเงินเดือนของบริษัท):
 *          ภงด.1/3 · ประกันสังคม · กองทุนสงเคราะห์ลูกจ้าง · ค่าไฟ · คืนค่าวัสดุ/ค่าบัตร · กยศ.
 *          · ขาด-ลา-มาสาย (สาย + ลาไม่รับค่าจ้าง คิดเองตามรอบ 26–25, วันขาดงาน HR คีย์) · คืนเงินยืม · ประกันผลงาน · อื่นๆ
 *
 *  สลิปที่ "ออก" แล้วเก็บในตาราง payslips ตัวเลขนิ่ง; ยอดคงเหลือ/ยอดสะสม (กยศ. คืนเงินยืม ประกันผลงาน) นับจากสลิปที่ออกแล้วเท่านั้น
 */
class PayrollService
{
    public const DEFAULT_SALARY_NOTE = 'ค่าเริ่มต้น — รอแก้เป็นเงินเดือนจริง';

    public function __construct(private HrRules $rules, private LateService $late, private OtPayService $ot) {}

    /** พนักงานที่อยู่ในเงินเดือนของเดือนนั้น ตามขอบเขตข้อมูลของผู้ดู (พ้นสภาพ: นับถึงเดือนที่พ้น; ไม่มีวันพ้นสภาพ = ไม่รวม) */
    public function roster(User $viewer, int $year, int $month): Builder
    {
        $start = CarbonImmutable::create($year, $month, 1);
        $end = $start->endOfMonth()->startOfDay();

        return Employee::withTrashed()->visibleTo($viewer)
            ->with(['department', 'position', 'salaries', 'payItems.payItem', 'payslips', 'deductions', 'payrollInputs' => fn ($q) => $q->where('year', $year)->where('month', $month)])
            ->where(fn ($q) => $q->whereNull('start_date')->orWhereDate('start_date', '<=', $end))
            ->where(fn ($q) => $q->where(fn ($a) => $a->where('status', '!=', 'resigned')->whereNull('deleted_at')->where(fn ($b) => $b->whereNull('end_date')->orWhereDate('end_date', '>=', $start)))
                ->orWhere(fn ($a) => $a->whereDate('end_date', '>=', $start)))
            ->orderBy('employee_code');
    }

    /** @return Collection<int, array{employee: Employee, slip: array}> ทุกคนที่ทำงานในเดือนนั้น เรียงตามหน่วยงาน */
    public function forMonth(User $viewer, int $year, int $month): Collection
    {
        return $this->roster($viewer, $year, $month)->get()
            ->map(fn (Employee $employee) => ['employee' => $employee, 'slip' => $this->slip($employee, $year, $month)])
            ->sortBy(fn (array $row) => ($row['employee']->department?->code ?? 'zzz').'|'.$row['employee']->employee_code)->values();
    }

    /** สลิปที่ออกแล้ว หรือฉบับร่างที่คำนวณสด */
    public function slip(Employee $employee, int $year, int $month): array
    {
        $issued = $employee->payslips->first(fn (Payslip $p) => $p->year === $year && $p->month === $month);
        if (! $issued) {
            return $this->draft($employee, $year, $month);
        }

        return [
            'year' => $year, 'month' => $month, 'status' => 'issued', 'issued_at' => $issued->issued_at,
            'salary' => $issued->salary, 'lines' => $issued->lines, 'info' => $issued->info ?? [],
            'income' => $issued->income, 'deduction' => $issued->deduction, 'net' => $issued->net, 'warnings' => [],
        ];
    }

    public function draft(Employee $employee, int $year, int $month): array
    {
        $start = CarbonImmutable::create($year, $month, 1);
        $end = $start->endOfMonth()->startOfDay();
        [$cycleFrom, $cycleTo] = $this->rules->cycle($year, $month);
        $payDays = (int) $this->rules->get('pay_days_per_month');
        $lines = [];
        $warnings = [];
        $add = function (string $code, string $name, string $side, float $amount, ?string $note = null, ?int $itemId = null) use (&$lines) {
            if (round($amount, 2) > 0) {
                $lines[] = ['code' => $code, 'name' => $name, 'side' => $side, 'amount' => round($amount, 2), 'note' => $note, 'item_id' => $itemId];
            }
        };
        $trim = fn (float $v, int $decimals = 2) => rtrim(rtrim(number_format($v, $decimals), '0'), '.');

        // ---------- เงินเดือน ----------
        $current = $employee->salaries->filter(fn ($s) => $s->effective_date->lte($end))->sortByDesc('effective_date')->first();
        $rate = $current ? (float) $current->base_salary : null;
        if ($rate === null) {
            $warnings[] = 'ยังไม่มีอัตราเงินเดือน';
        } elseif ($current->note === self::DEFAULT_SALARY_NOTE) {
            $warnings[] = 'ใช้เงินเดือนเริ่มต้น ยังไม่ใช่ตัวเลขจริง';
        }
        $from = $employee->start_date ? $start->max($employee->start_date->startOfDay()) : $start;
        $to = $employee->end_date ? $end->min($employee->end_date->startOfDay()) : $end;
        $days = $from->lte($to) ? (int) $from->diffInDays($to) + 1 : 0;
        $full = $days >= $start->daysInMonth;
        $salary = $rate === null ? 0.0 : ($full ? $rate : round($rate / $payDays * min($days, $payDays), 2));
        $add('salary', 'เงินเดือน', 'income', $salary, $full ? null : "ทำงาน {$days} วัน (คิด ÷ {$payDays})");

        // ---------- รายการรับประจำที่มีผลในเดือนนี้ ----------
        $items = $employee->payItems->filter(fn (EmployeePayItem $i) => $i->payItem && $i->effective_date->lte($end) && (! $i->end_date || $i->end_date->gte($start)));
        $ssoExtra = 0.0;
        foreach ($items->filter(fn ($i) => $i->payItem->side === 'income') as $item) {
            $add($item->payItem->code, $item->payItem->name, 'income', (float) $item->amount, $item->note, $item->id);
            $ssoExtra += $item->payItem->is_sso_base ? (float) $item->amount : 0;
        }

        // ---------- OT (ใบที่อนุมัติของเดือนนี้) ----------
        $requests = OtRequest::where('employee_id', $employee->id)->where('status', 'approved')
            ->whereDate('work_date', '>=', $start)->whereDate('work_date', '<=', $end)->get();
        $ot = $requests->isEmpty() ? null : $this->ot->compute($employee, $requests, $end);
        $otPay = (float) ($ot['payable'] ?? 0);
        $otHours = $ot ? array_sum($ot['hours']) : 0.0;
        $add('ot', 'ค่าล่วงเวลา', 'income', $otPay, $ot ? $trim($otHours).' ชม.'.(($ot['cut'] ?? 0) > 0 ? ' · เกินเพดาน ตัด '.number_format($ot['cut'], 2) : '') : null);
        $gross = round(collect($lines)->sum('amount'), 2);

        // ---------- รายหัก: เฉพาะรายการที่ติ๊กให้คนนี้ ----------
        $state = Deductions::state($employee);
        $inputs = $employee->payrollInputs->where('year', $year)->where('month', $month)->pluck('value', 'kind');
        $on = fn (string $kind) => $state[$kind]['enabled'];
        $input = fn (string $kind) => $on($kind) ? (float) ($inputs[$kind] ?? 0) : 0.0;

        // ขาด-ลา-มาสาย: สายเกินอนุโลม + ลาไม่รับค่าจ้าง (รอบตัดยอด) ระบบคิดเอง, วันขาดงาน HR คีย์ของเดือน
        $late = $this->late->deduction($employee, $year, $month);
        $unpaidDays = (float) LeaveRequest::with('leaveType')->where('employee_id', $employee->id)->where('status', 'approved')
            ->whereDate('start_date', '>=', $cycleFrom)->whereDate('start_date', '<=', $cycleTo)->get()
            ->filter(fn (LeaveRequest $l) => $l->leaveType && ! $l->leaveType->isPaidFor($employee, $l->start_date))->sum('days');
        $absentDays = $input('absence');
        $dayRate = $rate === null ? 0.0 : $rate / $payDays;
        [$lateAmount, $unpaidAmount, $absentAmount] = $on('absence')
            ? [(float) ($late['amount'] ?? 0), round($dayRate * $unpaidDays, 2), round($dayRate * $absentDays, 2)]
            : [0.0, 0.0, 0.0];
        $timeCut = $lateAmount + $unpaidAmount + $absentAmount;

        // ภงด.: ภงด.3 = % ของรายรับเดือนนั้น (หลังหักขาด-ลา-สาย) | ภงด.1 = ยอดประจำที่ใส่รายคน
        if ($on('tax')) {
            if ($state['tax']['mode'] === 'pnd1') {
                $add('tax', 'ภงด.1 ภาษีเงินได้', 'deduction', (float) $state['tax']['amount'], $state['tax']['note']);
            } else {
                $percent = (float) $this->rules->get('pnd3_percent');
                $base = max(0.0, $gross - $timeCut);
                $add('tax', 'ภงด.3 หัก ณ ที่จ่าย', 'deduction', round($base * $percent / 100, 2), $trim($percent).'% ของ '.number_format($base, 2));
            }
        }

        // ประกันสังคม: % ของค่าจ้างที่จ่ายจริง (ไม่รวม OT) ภายในฐานต่ำสุด–สูงสุด ปัดเป็นบาท
        $wage = $salary + $ssoExtra - $timeCut;
        $ssoBase = 0.0;
        $sso = 0.0;
        if ($on('sso') && $wage > 0) {
            $percent = (float) $this->rules->get('sso_percent');
            $ssoBase = min(max($wage, (float) $this->rules->get('sso_wage_min')), (float) $this->rules->get('sso_wage_max'));
            $sso = (float) round($ssoBase * $percent / 100);
            $add('social_insurance', 'ประกันสังคม '.$trim($percent).'%', 'deduction', $sso, 'ฐาน '.number_format($ssoBase).' บาท');
        }

        // กองทุนสงเคราะห์ลูกจ้าง: ยอดคงที่ต่อเดือน — ยอดรายคนถ้าใส่ไว้ ไม่งั้นใช้ยอดเริ่มต้นของบริษัท
        $own = (float) $state['welfare']['amount'];
        $welfare = $own > 0 ? $own : (float) $this->rules->get('welfare_fund_amount');
        if ($on('welfare') && $welfare > 0 && $wage > 0) {
            $add('welfare_fund', 'กองทุนสงเคราะห์ลูกจ้าง', 'deduction', round($welfare, 2));
        }

        $add('electric', 'ค่าไฟ', 'deduction', $input('electric'), $state['electric']['note']);
        $add('material', 'คืนค่าวัสดุ/ค่าบัตร', 'deduction', $input('material'), $state['material']['note']);

        if ($on('slf')) {
            [$amount, $note] = $this->capped($employee, 'slf', $state['slf'], (float) $state['slf']['amount'], $state['slf']['note']);
            $add('slf', 'กยศ.', 'deduction', $amount, $note);
        }

        $add('late', 'มาสาย', 'deduction', $lateAmount, "เกินอนุโลม {$late['minutes']} นาที");
        $add('unpaid_leave', 'ลาไม่รับค่าจ้าง', 'deduction', $unpaidAmount, $trim($unpaidDays, 3).' วัน');
        $add('absent', 'ขาดงาน', 'deduction', $absentAmount, $trim($absentDays).' วัน');

        if ($on('loan')) {
            [$amount, $note] = $this->capped($employee, 'loan', $state['loan'], (float) $state['loan']['amount'], $state['loan']['note']);
            $add('loan', 'คืนเงินยืม', 'deduction', $amount, $note);
        }

        // ประกันผลงาน: ยอดประจำของคนนั้น ถ้าไม่ใส่ = % ของค่า OT ตามกฎบริษัท
        if ($on('guarantee')) {
            $percent = (float) $this->rules->get('guarantee_ot_percent');
            $fixed = (float) $state['guarantee']['amount'];
            [$amount, $note] = $this->capped($employee, 'guarantee', $state['guarantee'],
                $fixed > 0 ? $fixed : round($otPay * $percent / 100, 2), $fixed > 0 ? null : $trim($percent).'% ของค่า OT');
            $add('work_insurance', 'ประกันผลงาน', 'deduction', $amount, $note);
        }

        $add('other', 'อื่นๆ'.($state['other']['note'] ? ' · '.$state['other']['note'] : ''), 'deduction', $input('other'));

        // รายการหักประจำแบบเดิม (employee_pay_items ฝั่งรายหัก) — แสดงในช่อง "อื่นๆ"
        foreach ($items->filter(fn ($i) => $i->payItem->side === 'deduction') as $item) {
            $add($item->payItem->code, $item->payItem->name, 'deduction', (float) $item->amount, $item->note, $item->id);
        }

        $income = round(collect($lines)->where('side', 'income')->sum('amount'), 2);
        $deduction = round(collect($lines)->where('side', 'deduction')->sum('amount'), 2);
        if ($deduction > $income) {
            $warnings[] = 'รายหักมากกว่ารายรับ';
        }

        return [
            'year' => $year, 'month' => $month, 'status' => 'draft', 'issued_at' => null,
            'salary' => $rate, 'lines' => $lines, 'income' => $income, 'deduction' => $deduction, 'net' => round($income - $deduction, 2),
            'info' => [
                'cycle' => [$cycleFrom->toDateString(), $cycleTo->toDateString()],
                'late_minutes' => $late['late'], 'late_excess' => $late['minutes'], 'unpaid_leave_days' => $unpaidDays, 'absent_days' => $absentDays,
                'ot_hours' => round($otHours, 2), 'sso_base' => $ssoBase, 'sso_employer' => $sso, 'work_days' => $full ? null : $days,
            ],
            'warnings' => $warnings,
        ];
    }

    /**
     * รายการแบบมียอดของพนักงาน (กยศ. / คืนเงินยืม / ประกันผลงาน): หัก/สะสมไปแล้วเท่าไร คงเหลือเท่าไร — คีย์ = รายการ
     *
     * @return Collection<string, array{name: string, per_period: string, principal: ?float, paid: float, remaining: ?float, active: bool}>
     */
    public function balances(Employee $employee): Collection
    {
        $state = Deductions::state($employee);
        $percent = (float) $this->rules->get('guarantee_ot_percent');

        return collect(Deductions::WITH_BALANCE)->mapWithKeys(function (string $kind) use ($employee, $state, $percent) {
            $cfg = $state[$kind];
            $paid = $this->paid($employee, $kind, $cfg);

            return [$kind => [
                'name' => Deductions::KINDS[$kind]['label'].($cfg['note'] ? " · {$cfg['note']}" : ''),
                'per_period' => (float) $cfg['amount'] > 0 ? number_format((float) $cfg['amount'], 2).' บาท'
                    : ($kind === 'guarantee' ? rtrim(rtrim(number_format($percent, 2), '0'), '.').'% ของค่า OT' : '–'),
                'principal' => $cfg['principal'],
                'paid' => $paid,
                'remaining' => $cfg['principal'] === null ? null : max(0.0, $cfg['principal'] - $paid),
                'active' => $cfg['enabled'],
            ]];
        })->filter(fn (array $row) => $row['active'] || $row['paid'] > 0);
    }

    /** ออกสลิปของเดือน (ทุกคนที่ยังเป็นร่างและมีอัตราเงินเดือน) — คืนจำนวนที่ออก */
    public function issue(User $viewer, int $year, int $month): int
    {
        $rows = $this->forMonth($viewer, $year, $month)->filter(fn (array $row) => $row['slip']['status'] === 'draft' && $row['slip']['salary'] !== null);

        DB::transaction(fn () => $rows->each(fn (array $row) => Payslip::create([
            'employee_id' => $row['employee']->id, 'year' => $year, 'month' => $month,
            'salary' => $row['slip']['salary'], 'income' => $row['slip']['income'], 'deduction' => $row['slip']['deduction'], 'net' => $row['slip']['net'],
            'lines' => $row['slip']['lines'], 'info' => $row['slip']['info'], 'issued_by' => $viewer->id, 'issued_at' => now(),
        ])));

        return $rows->count();
    }

    /** ยกเลิกการออกสลิปของเดือน (กลับเป็นร่าง คำนวณใหม่ได้) — เฉพาะคนในขอบเขตข้อมูลของผู้สั่ง */
    public function reopen(User $viewer, int $year, int $month): int
    {
        return Payslip::where('year', $year)->where('month', $month)
            ->whereIn('employee_id', Employee::withTrashed()->visibleTo($viewer)->select('id'))->delete();
    }

    /** รายการแบบมียอด: หักได้ไม่เกินยอดที่เหลือ */
    private function capped(Employee $employee, string $kind, array $cfg, float $amount, ?string $note): array
    {
        if ($cfg['principal'] !== null) {
            $remaining = max(0.0, $cfg['principal'] - $this->paid($employee, $kind, $cfg));
            $amount = min($amount, $remaining);
            $note = trim(($note ? "{$note} · " : '').($kind === 'guarantee' ? 'ถึงเป้าอีก ' : 'คงเหลือหลังหัก ').number_format($remaining - $amount, 2));
        }

        return [$amount, $note];
    }

    /** หัก/สะสมไปแล้ว = ยอดก่อนเข้าระบบ + ยอดในสลิปที่ออกแล้ว */
    private function paid(Employee $employee, string $kind, array $cfg): float
    {
        $codes = Deductions::KINDS[$kind]['codes'];

        return round($cfg['opening_paid'] + (float) $employee->payslips->sum(
            fn (Payslip $p) => collect($p->lines)->filter(fn (array $line) => $line['side'] === 'deduction' && in_array($line['code'], $codes, true))->sum('amount')
        ), 2);
    }
}
