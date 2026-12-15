<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** ผู้เกี่ยวข้องกับเหตุผลการลา (ข้อกำหนด 3.5) เช่น บิดา มารดา คู่สมรส */
class LeaveRelative extends Model
{
    protected $fillable = ['code', 'name', 'effective_from', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
