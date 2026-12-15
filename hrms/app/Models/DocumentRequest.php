<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * คำขอเอกสารจาก LINE (ข้อกำหนด 9.5) — ระบบรับและติดตามคำขอเท่านั้น ไม่ออกเอกสาร (ผู้ใช้กำหนด 14 ธ.ค. 2569)
 * ขอได้เดือนละ 1 ครั้งต่อชนิด (ปฏิเสธ/ยกเลิกไม่นับ) · HR ต้องจบภายใน 7 วันทำการ
 */
class DocumentRequest extends Model
{
    public const TYPES = ['employment' => 'หนังสือรับรองการทำงาน', 'salary' => 'หนังสือรับรองเงินเดือน', 'personal_data' => 'สำเนาข้อมูลส่วนบุคคลของตนเอง'];

    public const PURPOSES = ['bank' => 'ยื่นกู้ธนาคาร / สถาบันการเงิน', 'visa' => 'ขอวีซ่า / เดินทางต่างประเทศ', 'job' => 'สมัครงาน / ยื่นหน่วยงานอื่น', 'other' => 'อื่น ๆ'];

    public const LANGUAGES = ['th' => 'ไทย', 'en' => 'อังกฤษ'];

    public const STATUSES = ['submitted' => 'ยื่นแล้ว', 'accepted' => 'รับคำขอแล้ว', 'sent' => 'ส่งเอกสารแล้ว', 'rejected' => 'ปฏิเสธ', 'cancelled' => 'ยกเลิก'];

    public const OPEN = ['submitted', 'accepted'];

    public const DUE_WORKING_DAYS = 7;

    protected $fillable = ['employee_id', 'type', 'purpose', 'purpose_note', 'copies', 'language', 'agency', 'status', 'reject_reason', 'handled_by', 'accepted_at', 'sent_at'];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime', 'sent_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /** เลขที่คำขอ เช่น DR-00012 */
    public function number(): string
    {
        return 'DR-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    /** ชนิดที่เดือนนี้ขอไปแล้ว (นับทุกสถานะยกเว้นปฏิเสธ/ยกเลิก) */
    public static function usedTypesThisMonth(Employee $employee): array
    {
        return self::where('employee_id', $employee->id)->whereNotIn('status', ['rejected', 'cancelled'])
            ->where('created_at', '>=', now()->startOfMonth())->pluck('type')->unique()->values()->all();
    }

    /** กำหนดเสร็จ = 7 วันทำการหลังวันยื่น */
    public function dueDate(): CarbonImmutable
    {
        // shortcut: วันทำการ = จันทร์–ศุกร์ ไม่รวมวันหยุดปฏิทินสำนักงาน; ถ้า HR ทำงานวันเสาร์ด้วยค่อยเปลี่ยน
        $day = CarbonImmutable::parse($this->created_at)->startOfDay();
        $holidays = Holiday::where(fn ($q) => $q->whereNull('calendar')->orWhere('calendar', 'office'))
            ->whereBetween('date', [$day->toDateString(), $day->addDays(30)->toDateString()])
            ->pluck('date')->map->toDateString()->all();
        for ($left = self::DUE_WORKING_DAYS; $left > 0;) {
            $day = $day->addDay();
            $left -= ($day->isWeekend() || in_array($day->toDateString(), $holidays, true)) ? 0 : 1;
        }

        return $day;
    }

    public function overdue(): bool
    {
        return in_array($this->status, self::OPEN, true) && today()->gt($this->dueDate());
    }
}
