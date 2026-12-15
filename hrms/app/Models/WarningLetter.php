<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** ใบเตือน — สายสะสม (ระบบเสนอเป็น pending ให้ HR ออก) และเรื่องอื่นที่ HR บันทึกเอง; ใช้คิดหักโบนัส (HR.009.01-2569) */
class WarningLetter extends Model
{
    use LogsActivity;

    public const CATEGORIES = [
        'late' => 'มาปฏิบัติงานสาย',
        'absence' => 'ขาดงานโดยไม่ได้รับอนุญาต',
        'insubordination' => 'ขัดคำสั่งผู้บังคับบัญชา',
        'neglect' => 'ละทิ้งการปฏิบัติหน้าที่',
        'negligence' => 'ประมาทเลินเล่อในการปฏิบัติงาน',
        'illegal' => 'ทำผิดกฎหมาย',
        'other' => 'อื่น ๆ',
    ];

    public const KINDS = ['written' => 'ลายลักษณ์อักษร', 'verbal' => 'ด้วยวาจา'];

    public const STATUSES = ['pending' => 'รอออกใบเตือน', 'issued' => 'ออกแล้ว', 'cancelled' => 'ยกเลิก'];

    /** สาย: ลำดับที่ 4 = สะสมครบเกณฑ์ผิดร้ายแรง */
    public const LATE_SERIOUS = 4;

    protected $fillable = [
        'employee_id', 'year', 'category', 'subject', 'kind', 'sequence', 'late_minutes',
        'issued_date', 'detail', 'status', 'is_auto', 'created_by',
    ];

    protected $attributes = ['kind' => 'written', 'status' => 'pending', 'is_auto' => false];

    protected function casts(): array
    {
        return ['issued_date' => 'date', 'is_auto' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /** ใบเตือนที่มีผลต่อโบนัส: ลายลักษณ์อักษร และไม่ถูกยกเลิก */
    public function scopeCounting(Builder $query): Builder
    {
        return $query->where('kind', 'written')->where('status', '!=', 'cancelled');
    }

    /** กลุ่ม "เรื่องเดียวกัน" ของ HR.009 ข้อ 2.2–2.3 */
    public function getSubjectKeyAttribute(): string
    {
        return $this->category.'|'.mb_strtolower(trim((string) $this->subject));
    }

    public function getTitleAttribute(): string
    {
        if ($this->category === 'late') {
            return $this->sequence >= self::LATE_SERIOUS ? 'มาสายสะสมครบเกณฑ์ผิดร้ายแรง' : "มาสาย ครั้งที่ {$this->sequence}";
        }

        return $this->subject ?: (self::CATEGORIES[$this->category] ?? $this->category);
    }
}
