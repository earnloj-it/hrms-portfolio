<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class HrSetting extends Model
{
    use LogsActivity;

    protected $fillable = ['key', 'value', 'effective_from']; // effective_from เก็บเป็นข้อความ Y-m-d (ไม่ cast) ให้เทียบตรงกันทั้ง MySQL และ sqlite

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['key', 'value', 'effective_from'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
