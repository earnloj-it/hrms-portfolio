<?php

namespace App\Models;

use App\Models\Concerns\IsApprovable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class LeaveRequest extends Model
{
    use IsApprovable, LogsActivity;

    public const PERMISSION_MODULE = 'leave';

    // hour = รายชั่วโมง: days = ชั่วโมง ÷ pay_hours_per_day (ยื่นจาก LINE ได้ตาม config hr.hourly_leave_codes)
    public const DAY_PARTS = ['full' => 'เต็มวัน', 'am' => 'ครึ่งเช้า', 'pm' => 'ครึ่งบ่าย', 'hour' => 'รายชั่วโมง'];

    protected $fillable = [
        'employee_id', 'leave_type_id', 'start_date', 'end_date', 'day_part', 'days',
        'reason', 'attachment_path', 'attachment_check', 'created_by', 'exclude_from_bonus', 'leave_reason_id', 'leave_relative_id', 'substitute_employee_id',
    ];

    protected function casts(): array
    {
        return [
            'exclude_from_bonus' => 'boolean',
            'start_date' => 'date',
            'end_date' => 'date',
            'days' => 'float',
            'decided_at' => 'datetime',
            'approved1_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'start_date', 'end_date', 'days', 'decision_note'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function leaveReason(): BelongsTo
    {
        return $this->belongsTo(LeaveReason::class);
    }

    public function leaveRelative(): BelongsTo
    {
        return $this->belongsTo(LeaveRelative::class);
    }

    public function substitute(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'substitute_employee_id')->withTrashed();
    }

    /** ลากิจ/พักร้อน → กรรมการที่กำกับสายงาน, ลาอื่น → ฝ่ายบุคคล (ข้อกำหนด 3.4) */
    public function secondLevel(): ?string
    {
        return in_array($this->leaveType?->code, config('hr.director_leave_codes'), true) ? 'director' : 'hr';
    }
}
