<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class EmployeeDevice extends Model
{
    use LogsActivity;

    public const STATUSES = ['pending' => 'รออนุมัติ', 'approved' => 'ใช้งานได้', 'revoked' => 'ยกเลิก'];

    public const STATUS_COLORS = ['pending' => 'warning', 'approved' => 'success', 'revoked' => 'gray'];

    protected $fillable = ['employee_id', 'token_hash', 'label', 'status', 'approved_by', 'approved_at', 'last_used_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'last_used_at' => 'datetime'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    /** อนุมัติเครื่องนี้ = เครื่องเดิมของคนเดียวกันถูกยกเลิก (1 คน 1 เครื่อง) */
    public function approve(?User $by = null): void
    {
        self::where('employee_id', $this->employee_id)->whereKeyNot($this->id)->where('status', 'approved')->update(['status' => 'revoked']);
        $this->update(['status' => 'approved', 'approved_by' => $by?->id, 'approved_at' => now()]);
    }
}
