<?php

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ประวัติการย้ายหน่วยงาน 1 ครั้ง — สร้างเองจาก Employee::booted เมื่อ department_id เปลี่ยน
 * ผู้เรียกที่รู้รายละเอียด (วันที่มีผล หมายเหตุ ที่มา) ครอบการแก้ด้วย DepartmentMove::during()
 */
class DepartmentMove extends Model
{
    public const SOURCES = ['manual' => 'ย้ายในระบบ', 'legacyhr' => 'ตาม LegacyHR'];

    protected $table = 'employee_department_moves';

    protected $fillable = ['employee_id', 'from_department_id', 'to_department_id', 'effective_date', 'source', 'note', 'created_by'];

    /** @var array{effective_date?: string, note?: ?string, source?: string} */
    private static array $context = [];

    protected function casts(): array
    {
        return ['effective_date' => 'date'];
    }

    /** ให้การย้ายที่เกิดใน $work ใช้วันที่มีผล / หมายเหตุ / ที่มา ตาม $context */
    public static function during(array $context, Closure $work): mixed
    {
        $previous = self::$context;
        self::$context = $context;
        try {
            return $work();
        } finally {
            self::$context = $previous;
        }
    }

    public static function record(Employee $employee, ?int $from, ?int $to): self
    {
        return self::create([
            'employee_id' => $employee->id,
            'from_department_id' => $from,
            'to_department_id' => $to,
            'effective_date' => self::$context['effective_date'] ?? now()->toDateString(),
            'source' => self::$context['source'] ?? 'manual',
            'note' => filled(self::$context['note'] ?? null) ? self::$context['note'] : null,
            'created_by' => auth()->id(),
        ]);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'from_department_id');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'to_department_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
