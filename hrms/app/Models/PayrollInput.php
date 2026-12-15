<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** ตัวเลขที่คีย์รายเดือนของ 1 คน 1 รายการหัก (ค่าไฟ, คืนค่าวัสดุ/ค่าบัตร, อื่นๆ = บาท; ขาดงาน = วัน) */
class PayrollInput extends Model
{
    protected $fillable = ['employee_id', 'year', 'month', 'kind', 'value'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'month' => 'integer', 'value' => 'float'];
    }
}
