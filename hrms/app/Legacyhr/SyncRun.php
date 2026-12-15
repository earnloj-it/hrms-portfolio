<?php

namespace App\Legacyhr;

use Illuminate\Database\Eloquent\Model;

/** ผลการดึงข้อมูลจาก LegacyHR 1 ส่วนใน 1 รอบ */
class SyncRun extends Model
{
    public const UPDATED_AT = null;

    public const PARTS = [
        'employees' => 'พนักงาน',
        'holidays' => 'วันหยุดบริษัท',
        'schedule' => 'วันทำงาน/วันหยุดรายคน',
        'scans' => 'การสแกนนิ้ว',
        'leaves' => 'ใบลา',
        'cycle' => 'ยอดสาย/ขาดของรอบ',
        'finish' => 'คำนวณเวลารายวัน',
    ];

    protected $table = 'legacyhr_sync_runs';

    protected $fillable = ['part', 'from_date', 'to_date', 'ok', 'counts', 'message'];

    protected function casts(): array
    {
        return ['from_date' => 'date', 'to_date' => 'date', 'ok' => 'boolean', 'counts' => 'array', 'created_at' => 'datetime'];
    }
}
