<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** โควตาวันหยุดของพนักงานไซต์งานต่อเดือน (รวมวันหยุดหลังจ่ายค่าแรงของเดือนนั้นแล้ว — SITE_PAYDAY_OFF) */
class SiteOffQuota extends Model
{
    protected $fillable = ['employee_id', 'month', 'days'];

    protected function casts(): array
    {
        return ['month' => 'date'];
    }
}
