<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\LoanGuarantor;
use App\Models\LoanRequest;
use Carbon\CarbonImmutable;

/**
 * ตรวจสิทธิ์เงินกู้สวัสดิการ (ข้อกำหนด 19.1–19.2, ประกาศ HR.08.009-2568) และคุณสมบัติผู้ค้ำ LG1–LG4
 * shortcut: LV3 (สอบสวนวินัย) และ LV6 (ปิดบัญชีเดิมครบ 30 วัน) ยังไม่มีข้อมูลในระบบ ฝ่ายบุคคลตรวจเองตอนพิจารณา — ทำเมื่อมีบัญชีเงินกู้
 */
class WelfareLoan
{
    private const INTEREST = 0.05;      // ร้อยละ 5 ต่อปี ลดต้นลดดอก

    private const CUTOFF_DAY = 25;      // โอนถึงวันที่ 25 = หักงวดแรกสิ้นเดือนเดียวกัน

    /** L2 ตามอายุงาน (ปีเต็ม): [ร้อยละของฐานเงินเดือน, เพดานบาท, งวด] */
    private const L2_TIERS = [4 => [150, 50000, 5], 3 => [120, 40000, 4], 2 => [90, 30000, 3], 1 => [60, 20000, 2]];

    /**
     * @return array{blocks: list<array{text: string, until: ?CarbonImmutable}>, types: list<array<string, mixed>>, hasSalary: bool}
     */
    public static function check(Employee $employee, CarbonImmutable $today): array
    {
        $blocks = [];
        if ($employee->isOnProbation($today)) {
            $blocks[] = ['text' => 'ยังอยู่ระหว่างทดลองงาน', 'until' => null];
        }
        // shortcut: ใบเตือนยังไม่มีคอลัมน์ "วันกระทำผิด" จึงนับวันหมดผลจากวันออกใบเตือน + 1 ปี
        $lastWarning = $employee->warningLetters()->where('status', 'issued')->whereDate('issued_date', '>', $today->subYear())->max('issued_date');
        if ($lastWarning) {
            $blocks[] = ['text' => 'มีหนังสือเตือนที่ยังมีผล', 'until' => CarbonImmutable::parse($lastWarning)->addYear()];
        }
        if ($employee->end_date) {
            $blocks[] = ['text' => 'อยู่ระหว่างแจ้งลาออก', 'until' => null];
        }
        if (LoanRequest::open()->where('employee_id', $employee->id)->exists()) {
            $blocks[] = ['text' => 'มีคำขอกู้ที่ยังดำเนินการอยู่ (กู้ได้ครั้งละ 1 วงเงิน)', 'until' => null];
        }

        $months = $employee->start_date ? (int) $employee->start_date->diffInMonths($today) : 0;
        $salary = $employee->salaryOn($today);
        $tier = collect(self::L2_TIERS)->first(fn (array $tier, int $years) => $months >= $years * 12);
        $types = [
            self::type('L1', 'ช่วยเหลือค่าใช้จ่ายส่วนตัว', $months >= 6 ? [30, 10000, 1] : null, $employee->start_date?->toImmutable()->addMonths(6), $salary, $today),
            self::type('L2', 'ช่วยเหลือยามวิกฤตฉุกเฉิน', $tier, $employee->start_date?->toImmutable()->addYear(), $salary, $today),
        ];

        return ['blocks' => $blocks, 'types' => $types, 'hasSalary' => $salary !== null];
    }

    /** LG1 ผ่านทดลองงาน อายุงาน 6 เดือน ไม่แจ้งลาออก · LG3 ไม่ค้ำคำขออื่นอยู่ · LG4 ไม่ได้กู้อยู่ — LG2 (ไม่ใช่คู่สมรส) ผู้ค้ำรับรองเองตอนยินยอม */
    public static function guarantorOk(Employee $guarantor, Employee $borrower, CarbonImmutable $today): bool
    {
        return $guarantor->id !== $borrower->id
            && $guarantor->status !== 'resigned' && ! $guarantor->end_date
            && $guarantor->start_date && $guarantor->start_date->lte($today->subMonths(6))
            && ! $guarantor->isOnProbation($today)
            && ! LoanGuarantor::where('employee_id', $guarantor->id)->where('status', '!=', 'declined')->whereHas('loan', fn ($q) => $q->open())->exists()
            && ! LoanRequest::open()->where('employee_id', $guarantor->id)->exists();
    }

    private static function type(string $code, string $name, ?array $tier, ?CarbonImmutable $eligibleFrom, ?float $salary, CarbonImmutable $today): array
    {
        if (! $tier) {
            return ['code' => $code, 'name' => $name, 'eligibleFrom' => $eligibleFrom, 'max' => null];
        }
        [$percent, $cap, $installments] = $tier;
        $max = $salary === null ? null : (float) min($cap, floor($salary * $percent / 100));

        return ['code' => $code, 'name' => $name, 'eligibleFrom' => null, 'max' => $max, 'cap' => $cap, 'installments' => $installments,
            'schedule' => $max ? self::schedule($max, $installments, $today) : []];
    }

    /**
     * ตารางผ่อนประมาณการ: เงินต้นเท่ากันทุกงวด ดอกเบี้ยคิดจากเงินต้นคงเหลือตามจำนวนวัน ÷ 365 (สมมติรับเงินวันที่ $from หักทุกสิ้นเดือน)
     *
     * @return list<array{date: CarbonImmutable, principal: float, interest: float}>
     */
    public static function schedule(float $amount, int $installments, CarbonImmutable $from): array
    {
        $due = ($from->day <= self::CUTOFF_DAY ? $from : $from->addMonthNoOverflow())->endOfMonth()->startOfDay();
        $principal = round($amount / $installments, 2);
        $rows = [];
        for ($i = 1, $balance = $amount, $last = $from; $i <= $installments; $i++) {
            $pay = $i === $installments ? round($balance, 2) : $principal;
            $rows[] = ['date' => $due, 'principal' => $pay, 'interest' => round($balance * self::INTEREST * $last->diffInDays($due) / 365, 2)];
            $balance -= $pay;
            $last = $due;
            $due = $due->addMonthNoOverflow()->endOfMonth()->startOfDay();
        }

        return $rows;
    }
}
