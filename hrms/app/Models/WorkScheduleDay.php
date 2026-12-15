<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** วันทำงาน/วันหยุดของพนักงาน 1 คนใน 1 วัน (มีแถว = ใช้แทนวันทำงานตามกะ) — อ่านผ่าน App\Services\WorkSchedule */
class WorkScheduleDay extends Model
{
    public $timestamps = false;

    protected $fillable = ['employee_id', 'date', 'kind', 'shift_code', 'source'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
