<?php

namespace App\Models;

use App\Models\Concerns\IsApprovable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class OtRequest extends Model
{
    use IsApprovable, LogsActivity;

    public const PERMISSION_MODULE = 'ot';

    // ตามประเภทโอทีของ LegacyHR (docs/02 ข้อ 3)
    public const RATES = [
        '1.0' => 'โอทีล่วงเวลา x1.0 (วันทำงาน)',
        '1.5' => 'โอทีล่วงเวลา x1.5 (วันทำงาน)',
        '2.0' => 'โอทีวันหยุด x2.0',
        '3.0' => 'โอทีล่วงเวลาวันหยุด x3.0',
    ];

    // kind: driver_am = OT เช้าคนขับที่ระบบบันทึกจากสแกน (ข้อกำหนด 4.7) · driver_pm = OT เย็นคนขับที่ฝ่ายจัดซื้อสั่ง (ผู้ใช้กำหนด 14 ธ.ค. 2569)
    public const DRIVER_AM = 'driver_am';

    public const DRIVER_PM = 'driver_pm';

    protected $fillable = [
        'employee_id', 'work_date', 'start_time', 'end_time', 'rate', 'requested_minutes', 'reason', 'created_by', 'requested_by_employee_id', 'kind',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'rate' => 'float',
            'decided_at' => 'datetime',
        ];
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'requested_by_employee_id')->withTrashed();
    }

    public function approverEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'approver_employee_id')->withTrashed();
    }

    /** driver_pm: อนุมัติได้เฉพาะผู้อนุมัติที่ระบบเลือกหลังสแกนออก (PM ไซต์ที่สแกนครั้งสุดท้าย หรือหัวหน้าตามสายงาน) — ก่อนสแกนออกยังไม่มีใคร */
    public function isFirstEmployee(Employee $approver): bool
    {
        return $this->kind === self::DRIVER_PM
            ? $this->approver_employee_id === $approver->id
            : in_array($this->employee_id, $approver->subordinateIds(), true);
    }

    protected function firstStage(Builder $query, Employee $approver, array $team): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('kind')->orWhere('kind', '!=', self::DRIVER_PM))->whereIn('employee_id', $team))
            ->orWhere('approver_employee_id', $approver->id));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'work_date', 'start_time', 'end_time', 'rate', 'decision_note'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
