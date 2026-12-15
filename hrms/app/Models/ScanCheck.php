<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ผลกรองสแกนที่ต้องให้พนักงานยืนยันใน LINE (ข้อกำหนด 4.6 S2 S3 S5) — แยกจากข้อมูลดิบ attendance_punches */
class ScanCheck extends Model
{
    public const RULES = ['S2' => 'สแกนขณะเดินผ่านเครื่อง', 'S3' => 'พักกลางวันในสถานที่ทำงาน', 'S5' => 'ยืนยันชั่วโมง OT'];

    public const STATUSES = ['pending' => 'รอยืนยัน', 'yes' => 'ยืนยัน', 'no' => 'ปฏิเสธ', 'expired' => 'ไม่ตอบใน 24 ชม.'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['work_date' => 'date', 'punched_at' => 'datetime', 'answered_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /** เจ้าของตอบขณะรอ · S3 ที่เจ้าของไม่ตอบใน 24 ชม. หัวหน้างานยืนยันแทน (S6) */
    public function canBeAnsweredBy(Employee $who): bool
    {
        return ($this->status === 'pending' && $who->id === $this->employee_id)
            || ($this->status === 'expired' && $this->rule === 'S3' && in_array($this->employee_id, $who->subordinateIds(), true));
    }
}
