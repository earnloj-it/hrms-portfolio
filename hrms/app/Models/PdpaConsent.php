<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** การรับทราบประกาศความเป็นส่วนตัว (PDPA) ของพนักงาน — กดใน LINE ก่อนผูกบัญชี */
class PdpaConsent extends Model
{
    /** เปลี่ยนเนื้อหาประกาศเมื่อไร ขึ้นฉบับใหม่ — พนักงานทุกคนจะถูกขอให้กดรับทราบอีกครั้ง */
    public const VERSION = '2570-v2';

    protected $fillable = ['employee_id', 'notice_version', 'line_user_id', 'consented_at', 'withdrawn_at'];

    protected function casts(): array
    {
        return ['consented_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    /** การรับทราบที่ใช้อยู่ของพนักงาน (ฉบับปัจจุบัน ยังไม่ถอน) */
    public static function current(Employee $employee): ?self
    {
        return self::where('employee_id', $employee->id)->where('notice_version', self::VERSION)
            ->whereNull('withdrawn_at')->latest('consented_at')->first();
    }

    public static function record(Employee $employee, ?string $lineUserId): self
    {
        activity()->performedOn($employee)->log('รับทราบประกาศความเป็นส่วนตัว ฉบับ '.self::VERSION);

        return self::create([
            'employee_id' => $employee->id, 'notice_version' => self::VERSION,
            'line_user_id' => $lineUserId, 'consented_at' => now(),
        ]);
    }
}
