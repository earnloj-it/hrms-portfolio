<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveType extends Model
{
    protected $fillable = [
        'code', 'name', 'is_paid', 'advance_days', 'retro_days', 'max_consecutive_days',
        'requires_attachment', 'quota_rules', 'shares_quota_with_id', 'is_active',
        'block_adjacent_holiday', 'use_after_type_id', 'unlimited_quota', 'count_calendar_days',
        'paid_days_limit', 'paid_during_probation', 'counts_for_bonus',
    ];

    protected $attributes = ['paid_during_probation' => true];

    protected function casts(): array
    {
        return [
            'block_adjacent_holiday' => 'boolean',
            'unlimited_quota' => 'boolean',
            'count_calendar_days' => 'boolean',
            'paid_during_probation' => 'boolean',
            'counts_for_bonus' => 'boolean',
            'is_paid' => 'boolean',
            'requires_attachment' => 'boolean',
            'quota_rules' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /** อยู่ในส่วน "ลาอื่นๆ" (ลาคลอด ลาทำหมัน ลาทหาร) ของหน้า LIFF */
    public function isOther(): bool
    {
        return in_array($this->code, config('hr.leave_other_codes'), true);
    }

    /** คีย์เรียงลำดับในหน้า LIFF: ตาม hr.leave_order → ที่เหลือตามชื่อ → ลาอื่นๆ ล่างสุด */
    public function displayOrder(): string
    {
        $at = array_search($this->code, config('hr.leave_order'), true);

        return ($this->isOther() ? '2' : '1').sprintf('%03d', $at === false ? 999 : $at).$this->name;
    }

    public function sharesQuotaWith(): BelongsTo
    {
        return $this->belongsTo(self::class, 'shares_quota_with_id');
    }

    public function useAfterType(): BelongsTo
    {
        return $this->belongsTo(self::class, 'use_after_type_id');
    }

    /** ลาแล้วได้ค่าจ้างหรือไม่ ณ วันนั้น — ทดลองงานได้ค่าจ้างเฉพาะประเภทที่เปิด "ได้ค่าจ้างช่วงทดลองงาน" */
    public function isPaidFor(Employee $employee, CarbonInterface $date): bool
    {
        return $this->is_paid && ($this->paid_during_probation || ! $employee->isOnProbation($date));
    }

    /** ประเภทที่ถือโควตาจริง (ตัวเอง หรือประเภทที่ใช้โควตาร่วม) */
    public function quotaOwner(): self
    {
        return $this->sharesQuotaWith ?? $this;
    }

    /** id ทุกประเภทที่กินโควตาก้อนเดียวกัน */
    public function quotaGroupIds(): array
    {
        $owner = $this->quotaOwner();

        return self::where('shares_quota_with_id', $owner->id)->pluck('id')->push($owner->id)->unique()->values()->all();
    }

    /**
     * สิทธิ์ลาต่อปี (วัน) ตามประเภทพนักงาน + อายุงาน ณ วันที่ลา
     * null = ไม่จำกัด (ลาไม่รับค่าจ้างที่ไม่ตั้ง rule) | 0 = ไม่มีสิทธิ์
     */
    public function entitlementFor(Employee $employee, CarbonInterface $asOf): ?float
    {
        $owner = $this->quotaOwner();
        if ($owner->unlimited_quota) {
            return null;
        }
        $rules = collect($owner->quota_rules ?? [])->where('employment_type', $employee->employment_type);

        if ($rules->isEmpty()) {
            return $owner->is_paid ? 0.0 : null;
        }

        $months = $employee->start_date ? (int) $employee->start_date->diffInMonths($asOf) : 0;
        $rule = $rules->where('min_months', '<=', $months)->sortByDesc('min_months')->first();

        return $rule ? (float) $rule['days'] : 0.0;
    }
}
