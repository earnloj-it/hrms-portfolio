<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** แม่แบบใบหน้าสำหรับยืนยันตัวตอนลงเวลาสำรอง — ข้อมูลชีวภาพ (PDPA) เก็บเฉพาะชุดตัวเลข เข้ารหัส ไม่เก็บรูป (โหมดทดลอง model = mock: เก็บภาพเข้ารหัสที่ photoPath แทน) */
class EmployeeFace extends Model
{
    protected $fillable = ['employee_id', 'embedding', 'model', 'consented_at'];

    protected $hidden = ['embedding'];

    protected function casts(): array
    {
        return ['embedding' => 'encrypted:array', 'consented_at' => 'datetime'];
    }

    public static function photoPath(int $employeeId): string
    {
        return "employee-faces/{$employeeId}.enc";
    }

    protected static function booted(): void
    {
        // ลบแถว = ลบภาพด้วยเสมอ — ผู้เรียกต้องลบผ่าน model (->get()->each->delete()) ไม่ใช่ query
        static::deleted(fn (self $face) => Storage::disk('local')->delete(self::photoPath($face->employee_id)));
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
