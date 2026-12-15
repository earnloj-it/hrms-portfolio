<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeviceCommand extends Model
{
    protected $fillable = ['sn', 'command', 'status', 'return_code', 'raw_result', 'sent_at', 'done_at'];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'done_at' => 'datetime',
        ];
    }
}
