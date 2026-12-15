<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendancePunch extends Model
{
    protected $fillable = [
        'source', 'device_sn', 'pin', 'punched_at', 'status', 'verify_type', 'work_code',
        'checkin_location_id', 'employee_device_id', 'latitude', 'longitude', 'accuracy_m', 'distance_m', 'selfie_path', 'face_distance', 'ip', 'flag_reason',
    ];

    // จับคู่ด้วย PIN บนเครื่องสแกน (ไม่มี FK — punch มาก่อนลงทะเบียนพนักงานได้)
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'pin', 'scan_pin')->withTrashed();
    }

    public function checkinLocation(): BelongsTo
    {
        return $this->belongsTo(CheckinLocation::class);
    }

    protected function casts(): array
    {
        return ['punched_at' => 'datetime', 'latitude' => 'float', 'longitude' => 'float'];
    }
}
