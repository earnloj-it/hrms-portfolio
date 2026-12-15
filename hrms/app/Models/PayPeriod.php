<?php

namespace App\Models;

use App\Services\AttendanceProcessor;
use App\Support\HrRules;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class PayPeriod extends Model
{
    use LogsActivity;

    public const THAI_MONTHS = [1 => 'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];

    protected $fillable = ['year', 'month', 'start_date', 'end_date', 'status', 'locked_by', 'locked_at'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'locked_at' => 'datetime'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function locker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    public function getLabelAttribute(): string
    {
        return self::THAI_MONTHS[$this->month].' '.($this->year + 543);
    }

    public function isLocked(): bool
    {
        return $this->status === 'locked';
    }

    /**
     * งวดเวลาของเดือน = รอบตัดยอดตามกฎบริษัท (ค่าเริ่มต้น 26 เดือนก่อน – 25 เดือนนี้; ตั้ง cutoff 0 = 1 – สิ้นเดือน)
     * เงินเดือนจ่ายสิ้นเดือน แต่ข้อมูล สาย/ลา/ขาด ปิดที่วันตัดยอด — OT นับ 1 – สิ้นเดือนแยกต่างหาก
     */
    public static function forMonth(int $year, int $month): self
    {
        [$start, $end] = app(HrRules::class)->cycle($year, $month);

        return self::firstOrCreate(['year' => $year, 'month' => $month], ['start_date' => $start, 'end_date' => $end]);
    }

    /** งวดที่ยังเปิดอยู่: จัดวันที่ให้ตรงรอบตัดยอดปัจจุบัน (งวดที่ล็อกแล้วไม่แตะ) @return int จำนวนงวดที่เปลี่ยน */
    public static function realignOpen(): int
    {
        $changed = 0;
        foreach (self::where('status', '!=', 'locked')->get() as $period) {
            [$start, $end] = app(HrRules::class)->cycle($period->year, $period->month);
            if (! $period->start_date->equalTo($start) || ! $period->end_date->equalTo($end)) {
                $period->update(['start_date' => $start, 'end_date' => $end]);
                $changed++;
            }
        }

        return $changed;
    }

    /** วันที่นี้อยู่ในงวดที่ล็อกแล้วหรือไม่ — ใช้กันการยื่น/อนุมัติคำขอย้อนเข้าไปในงวดที่ปิด */
    public static function isRangeLocked(CarbonInterface|string $from, CarbonInterface|string $to): bool
    {
        return self::where('status', 'locked')->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)->exists();
    }

    /** ล็อก = คำนวณรอบสุดท้าย แล้วตรึง attendance_days ทั้งงวด */
    public function lock(User $user): void
    {
        DB::transaction(function () use ($user) {
            app(AttendanceProcessor::class)->processRange($this->start_date, $this->end_date);
            AttendanceDay::whereBetween('work_date', [$this->start_date, $this->end_date])->update(['is_locked' => true]);
            $this->update(['status' => 'locked', 'locked_by' => $user->id, 'locked_at' => now()]);
        });
    }

    public function unlock(): void
    {
        DB::transaction(function () {
            AttendanceDay::whereBetween('work_date', [$this->start_date, $this->end_date])->update(['is_locked' => false]);
            $this->update(['status' => 'open', 'locked_by' => null, 'locked_at' => null]);
        });
    }

    /** คำขอที่ยังค้างในงวด — ให้ HR เห็นก่อนกดล็อก */
    public function pendingCounts(): array
    {
        return [
            'ใบลา' => LeaveRequest::where('status', 'pending')->whereDate('start_date', '<=', $this->end_date)->whereDate('end_date', '>=', $this->start_date)->count(),
            'OT' => OtRequest::where('status', 'pending')->whereBetween('work_date', [$this->start_date, $this->end_date])->count(),
            'ปรับเวลา' => TimeAdjustment::where('status', 'pending')->whereBetween('work_date', [$this->start_date, $this->end_date])->count(),
        ];
    }
}
