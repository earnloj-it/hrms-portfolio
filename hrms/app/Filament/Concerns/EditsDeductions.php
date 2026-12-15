<?php

namespace App\Filament\Concerns;

use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\PayrollInput;
use App\Models\Payslip;
use App\Support\Deductions;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;

/**
 * แก้ "ใครหักอะไร" จากหน้าจอ (ตารางรวมทุกคน และแท็บเงินเดือนของพนักงาน) — เฉพาะ deduction.manage และคนในขอบเขตข้อมูลของผู้แก้
 * หน้าที่ใช้ต้องมี property $month (Y-m) สำหรับตัวเลขที่คีย์รายเดือน
 */
trait EditsDeductions
{
    /** ติ๊ก/เอาติ๊กออก */
    public function tickDeduction(int $employeeId, string $kind, bool $on): void
    {
        $this->deductionRow($employeeId, $kind)->fill(['enabled' => $on])->save();
        $this->afterDeductionEdit();
    }

    /** ตั้งค่าประจำของรายการ: mode | amount | principal | opening_paid | note */
    public function setDeduction(int $employeeId, string $kind, string $field, mixed $value): void
    {
        $value = match ($field) {
            'mode' => in_array($value, ['pnd1', 'pnd3'], true) ? $value : abort(422),
            'amount', 'principal' => $this->money($value),
            'opening_paid' => $this->money($value) ?? 0,
            'note' => trim((string) $value) === '' ? null : mb_substr(trim((string) $value), 0, 255),
            default => abort(422),
        };
        $this->deductionRow($employeeId, $kind)->fill([$field => $value])->save();
        $this->afterDeductionEdit();
    }

    /** ตัวเลขของเดือนที่เปิดอยู่ (บาท; ขาดงาน = วัน) — เดือนที่ออกสลิปของคนนั้นแล้วแก้ไม่ได้ */
    public function setPayrollInput(int $employeeId, string $kind, mixed $value): void
    {
        abort_unless(in_array($kind, Deductions::monthlyKinds(), true), 422);
        $employee = $this->deductionEmployee($employeeId);
        $month = $this->deductionMonth();
        $key = ['employee_id' => $employee->id, 'year' => $month->year, 'month' => $month->month];

        if (Payslip::where($key)->exists()) {
            Notification::make()->title('เดือนนี้ออกสลิปของคนนี้แล้ว')->body('ยกเลิกการออกสลิปก่อน จึงจะแก้ตัวเลขของเดือนนี้ได้')->warning()->send();

            return;
        }

        $value = $this->money($value);
        if ($value === null || $value == 0) {
            PayrollInput::where($key)->where('kind', $kind)->delete();
        } else {
            PayrollInput::updateOrCreate($key + ['kind' => $kind], ['value' => $value]);
        }
        $this->afterDeductionEdit();
    }

    /** หน้าที่ไม่ต้องวาดใหม่หลังแก้ (ตารางรวม) ให้ override เป็น skipRender() */
    protected function afterDeductionEdit(): void {}

    protected function deductionMonth(): CarbonImmutable
    {
        return rescue(fn () => CarbonImmutable::createFromFormat('!Y-m', (string) $this->month), null, false) ?: CarbonImmutable::today()->startOfMonth();
    }

    private function deductionEmployee(int $employeeId): Employee
    {
        abort_unless(auth()->user()->can('deduction.manage'), 403);

        return Employee::withTrashed()->visibleTo(auth()->user())->findOrFail($employeeId);
    }

    private function deductionRow(int $employeeId, string $kind): EmployeeDeduction
    {
        abort_unless(isset(Deductions::KINDS[$kind]), 422);
        $employee = $this->deductionEmployee($employeeId);

        return EmployeeDeduction::firstOrNew(['employee_id' => $employee->id, 'kind' => $kind], ['enabled' => Deductions::KINDS[$kind]['default']]);
    }

    /** ตัวเลขจากช่องกรอก: ว่าง = null, ติดลบ/ไม่ใช่ตัวเลข = ปฏิเสธ */
    private function money(mixed $value): ?float
    {
        $value = str_replace([',', ' '], '', (string) $value);
        if ($value === '') {
            return null;
        }
        abort_unless(is_numeric($value) && (float) $value >= 0 && (float) $value < 100000000, 422);

        return round((float) $value, 2);
    }
}
