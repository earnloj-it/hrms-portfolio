<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\EmployeeSalary;
use App\Services\PayrollService;
use Illuminate\Console\Command;

/** ตั้งเงินเดือนเริ่มต้นให้พนักงานที่ยังไม่มีอัตราเงินเดือนเลย (ไม่แตะคนที่มีแล้ว) — ติดหมายเหตุให้รู้ว่ายังไม่ใช่ตัวเลขจริง */
class DefaultSalary extends Command
{
    protected $signature = 'hr:default-salary {amount=15000} {--date=2026-01-01 : มีผลตั้งแต่} {--dry-run}';

    protected $description = 'ตั้งเงินเดือนเริ่มต้นให้พนักงานที่ยังไม่มีอัตราเงินเดือน';

    public function handle(): int
    {
        $amount = (float) $this->argument('amount');
        if ($amount <= 0) {
            $this->error('จำนวนเงินต้องมากกว่า 0');

            return self::FAILURE;
        }
        $employees = Employee::where('status', '!=', 'resigned')->whereDoesntHave('salaries')->get();
        if (! $this->option('dry-run')) {
            foreach ($employees as $employee) {
                EmployeeSalary::create(['employee_id' => $employee->id, 'effective_date' => $this->option('date'), 'base_salary' => $amount, 'note' => PayrollService::DEFAULT_SALARY_NOTE]);
            }
        }
        $this->info(($this->option('dry-run') ? '[dry-run] ' : '').'ตั้งเงินเดือนเริ่มต้น '.number_format($amount)." บาท ให้ {$employees->count()} คน (คนที่มีอัตราอยู่แล้วไม่ถูกแตะ)");

        return self::SUCCESS;
    }
}
