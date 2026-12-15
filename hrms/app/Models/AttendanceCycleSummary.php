<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** ยอดสรุปเวลารายรอบที่ยกมาจากระบบเดิม — ดู migration create_attendance_cycle_summaries_table */
class AttendanceCycleSummary extends Model
{
    protected $fillable = [
        'employee_id', 'year', 'month', 'from_date', 'to_date',
        'work_days', 'present_days', 'late_count', 'late_minutes', 'absent_days', 'source',
    ];

    protected function casts(): array
    {
        return ['from_date' => 'date', 'to_date' => 'date', 'work_days' => 'float', 'present_days' => 'float', 'absent_days' => 'float'];
    }
}
