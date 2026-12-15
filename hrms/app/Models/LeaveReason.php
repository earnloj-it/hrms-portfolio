<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** สาเหตุการลากิจ/ลากิจฉุกเฉิน (ข้อกำหนด 3.5) — relatives = ผู้เกี่ยวข้องที่เลือกคู่กับสาเหตุนี้ได้ */
class LeaveReason extends Model
{
    protected $fillable = ['code', 'name', 'evidence', 'requires_attachment', 'max_days', 'is_regulation', 'effective_from', 'is_active'];

    protected function casts(): array
    {
        return ['max_days' => 'float', 'is_regulation' => 'boolean', 'requires_attachment' => 'boolean', 'is_active' => 'boolean'];
    }

    public function relatives(): BelongsToMany
    {
        return $this->belongsToMany(LeaveRelative::class, 'leave_reason_relative');
    }
}
