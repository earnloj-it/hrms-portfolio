<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class EmployeePayItem extends Model
{
    use LogsActivity;

    protected $fillable = ['employee_id', 'pay_item_id', 'amount', 'effective_date', 'end_date', 'note'];

    protected function casts(): array
    {
        return ['effective_date' => 'date', 'end_date' => 'date', 'amount' => 'decimal:2'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['employee_id', 'pay_item_id', 'effective_date', 'end_date'])->dontSubmitEmptyLogs();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function payItem(): BelongsTo
    {
        return $this->belongsTo(PayItem::class);
    }
}
