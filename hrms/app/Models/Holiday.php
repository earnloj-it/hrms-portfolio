<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    public const TYPES = ['public' => 'วันหยุดนักขัตฤกษ์', 'company' => 'วันหยุดบริษัท', 'payday' => 'วันหยุดหลังจ่ายค่าแรง (นับในโควตาไซต์งาน)'];

    /** ว่าง (null) = ใช้ทั้งสองปฏิทิน */
    public const CALENDARS = ['office' => 'สำนักงาน', 'site' => 'ไซต์งาน'];

    protected $fillable = ['date', 'name', 'type', 'calendar'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    /** วันหยุดที่ใช้กับพนักงานคนนี้ */
    public function scopeFor(Builder $query, Employee $employee): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('calendar')->orWhere('calendar', $employee->holiday_calendar));
    }

    public function appliesTo(Employee $employee): bool
    {
        return $this->calendar === null || $this->calendar === $employee->holiday_calendar;
    }

    /** ชื่อ + ปฏิทิน เมื่อใช้เฉพาะปฏิทินเดียว เช่น "วันหยุดหลังจ่ายค่าแรง (ไซต์งาน)" */
    public function label(): string
    {
        return $this->name.($this->calendar ? ' ('.self::CALENDARS[$this->calendar].')' : '');
    }
}
