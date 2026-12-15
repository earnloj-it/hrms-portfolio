<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveOpeningBalance extends Model
{
    protected $fillable = ['employee_id', 'leave_type_id', 'year', 'entitlement', 'used', 'source'];

    protected function casts(): array
    {
        return ['entitlement' => 'float', 'used' => 'float'];
    }
}
