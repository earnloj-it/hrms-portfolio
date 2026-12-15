<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    public const WEEKDAYS = [1 => 'จันทร์', 2 => 'อังคาร', 3 => 'พุธ', 4 => 'พฤหัสบดี', 5 => 'ศุกร์', 6 => 'เสาร์', 7 => 'อาทิตย์'];

    protected $fillable = [
        'code', 'name', 'start_time', 'end_time', 'break_start', 'break_end',
        'work_days', 'late_grace_minutes', 'requires_scan', 'is_default', 'is_active',
    ];

    // requires_scan: ค่าที่นำเข้าจาก LegacyHR (กะ "ไม่ต้องลงเวลา") เก็บไว้อ้างอิงเท่านั้น — การคิดเวลาใช้ Department::requires_scan (Employee::requiresScan)
    protected $attributes = ['requires_scan' => true];

    protected function casts(): array
    {
        return [
            'requires_scan' => 'boolean',
            'work_days' => 'array',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // กะ default มีได้กะเดียว
        static::saved(function (Shift $shift) {
            if ($shift->is_default) {
                static::whereKeyNot($shift->id)->where('is_default', true)->update(['is_default' => false]);
            }
        });
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    public function worksOn(int $isoWeekday): bool
    {
        return in_array($isoWeekday, array_map('intval', $this->work_days ?? []), true);
    }

    /** จุดสแกนของกะ (ข้อกำหนด 3.6 SCAN_POINTS): เข้างาน · พักกลางวัน · กลับเข้างาน · เลิกงาน — กะที่ไม่มีเวลาพักเหลือ 2 จุด */
    public function scanPoints(): array
    {
        return array_map(fn (string $time) => substr($time, 0, 5), array_filter([
            'in' => $this->start_time, 'break_out' => $this->break_start, 'break_in' => $this->break_end, 'out' => $this->end_time,
        ]));
    }
}
