<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** "ใครหักอะไร" — การตั้งค่ารายการหัก 1 รายการของ 1 คน (ดู App\Support\Deductions) */
class EmployeeDeduction extends Model
{
    use LogsActivity;

    protected $fillable = ['employee_id', 'kind', 'enabled', 'mode', 'amount', 'principal', 'opening_paid', 'note'];

    protected $attributes = ['opening_paid' => 0];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'amount' => 'decimal:2', 'principal' => 'decimal:2', 'opening_paid' => 'decimal:2'];
    }

    /** บันทึกว่าใครแก้รายการไหน (ไม่เก็บตัวเลขเงินลง log) */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['employee_id', 'kind', 'enabled', 'mode'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
