<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** คำขอกู้เงินสวัสดิการ (ข้อกำหนด 19) — รอบแรก: ยื่นจาก LINE จนผู้ค้ำครบแล้วรอพิจารณา; ขั้นอนุมัติ/สัญญา/บัญชีเงินกู้ยังไม่ทำ */
class LoanRequest extends Model
{
    public const TYPES = ['L1' => 'ช่วยเหลือค่าใช้จ่ายส่วนตัว', 'L2' => 'ช่วยเหลือยามวิกฤตฉุกเฉิน'];

    public const STATUSES = ['guarantors' => 'รอผู้ค้ำประกัน', 'pending' => 'รอพิจารณา', 'cancelled' => 'ยกเลิก'];

    public const OPEN = ['guarantors', 'pending'];

    protected $fillable = ['employee_id', 'type', 'purpose', 'amount', 'installments', 'status', 'declared_at'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'declared_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function guarantors(): HasMany
    {
        return $this->hasMany(LoanGuarantor::class);
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', self::OPEN);
    }
}
