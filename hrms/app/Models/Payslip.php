<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** สลิปเงินเดือนที่ออกแล้วของ 1 คน 1 เดือน — ตัวเลขนิ่ง (สลิปที่ยังไม่ออกคำนวณสดจาก PayrollService) */
class Payslip extends Model
{
    protected $fillable = ['employee_id', 'year', 'month', 'salary', 'income', 'deduction', 'net', 'lines', 'info', 'issued_by', 'issued_at'];

    protected function casts(): array
    {
        return ['lines' => 'array', 'info' => 'array', 'issued_at' => 'datetime', 'salary' => 'float', 'income' => 'float', 'deduction' => 'float', 'net' => 'float'];
    }
}
