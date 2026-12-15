<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class EmployeeSalary extends Model
{
    use LogsActivity;

    protected $fillable = ['employee_id', 'effective_date', 'base_salary', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['effective_date' => 'date', 'base_salary' => 'decimal:2'];
    }

    // audit: บันทึกว่าใครแก้เมื่อไร แต่ไม่เก็บตัวเลขเงินเดือนลง log (log เปิดดูได้กว้างกว่า)
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['employee_id', 'effective_date'])->dontSubmitEmptyLogs();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }
}
