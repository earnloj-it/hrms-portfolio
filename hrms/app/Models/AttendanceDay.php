<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceDay extends Model
{
    public const STATUSES = [
        'present' => 'มาปกติ',
        'late' => 'สาย',
        'incomplete' => 'สแกนไม่ครบ',
        'absent' => 'ขาดงาน',
        'leave' => 'ลา',
        'off' => 'วันหยุดประจำสัปดาห์',
        'holiday' => 'วันหยุดนักขัตฤกษ์',
        'pending' => 'รอข้อมูล (วันนี้)',
    ];

    public const STATUS_COLORS = [
        'present' => 'success', 'late' => 'warning', 'incomplete' => 'warning', 'absent' => 'danger', 'leave' => 'info',
        'off' => 'gray', 'holiday' => 'info', 'pending' => 'gray',
    ];

    protected $fillable = [
        'employee_id', 'work_date', 'shift_id', 'day_type', 'status', 'first_in', 'last_out', 'punch_count',
        'late_minutes', 'early_leave_minutes', 'worked_minutes', 'absent_days', 'leave_days', 'leave_type_id', 'ot_minutes', 'is_locked', 'computed_at',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'first_in' => 'datetime',
            'last_out' => 'datetime',
            'absent_days' => 'float',
            'leave_days' => 'float',
            'is_locked' => 'boolean',
            'computed_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }
}
