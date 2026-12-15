<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayItem extends Model
{
    public const SIDES = ['income' => 'รายรับ', 'deduction' => 'รายหัก'];

    public const CALC_TYPES = [
        'constant' => 'ประจำทุกงวด',
        'period' => 'คีย์รายงวด',
        'auto' => 'ระบบคำนวณ',
        'fund' => 'กองทุน',
        'loan' => 'ผ่อนชำระ',
    ];

    protected $fillable = ['code', 'name', 'name_en', 'side', 'calc_type', 'is_taxable', 'is_sso_base', 'is_active'];

    protected function casts(): array
    {
        return ['is_taxable' => 'boolean', 'is_sso_base' => 'boolean', 'is_active' => 'boolean'];
    }
}
