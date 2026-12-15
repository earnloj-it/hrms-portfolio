<?php

namespace App\Models;

use App\Models\Concerns\IsApprovable;
use App\Services\AttendanceProcessor;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class TimeAdjustment extends Model
{
    use IsApprovable, LogsActivity;

    public const PERMISSION_MODULE = 'adjust';

    public const DIRECTIONS = ['in' => 'เข้างาน', 'out' => 'ออกงาน'];

    /** สาเหตุตามแบบฟอร์มใบบันทึกเวลา (ข้อกำหนด 5.2) — T03–T05 ต้องแนบหลักฐาน, T04–T05 ต้องระบุสถานที่/รายละเอียด */
    public const CAUSES = [
        'T01' => 'ลืมสแกน',
        'T02' => 'สแกนแล้วเครื่องไม่อ่าน',
        'T03' => 'เครื่องเสียหรือขาดการติดต่อ',
        'T04' => 'ปฏิบัติงานนอกสถานที่',
        'T05' => 'ประชุมหรือติดต่องานนอกบริษัท',
    ];

    /** สาเหตุที่นับเป็น "ลืมลงเวลา" ได้: T01 นับเสมอ · T02 นับเมื่อคัดกรองแล้วเข้าข่าย (countsAsForgot) */
    private const FORGOT_WINDOW_MINUTES = 30;

    private const REPEAT_DAYS = 7;

    protected $fillable = ['employee_id', 'work_date', 'punch_time', 'direction', 'reason', 'created_by', 'cause', 'attachment_path'];

    protected function casts(): array
    {
        return ['work_date' => 'date', 'decided_at' => 'datetime', 'approved1_at' => 'datetime'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'work_date', 'punch_time', 'direction', 'decision_note'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    /** ใบบันทึกเวลา: ลำดับ 2 = ฝ่ายบุคคล (ข้อกำหนด 3.4) */
    public function secondLevel(): ?string
    {
        return 'hr';
    }

    /** เครื่องสแกนที่พนักงานใช้: เครื่องของไซต์เดียวกัน · ไซต์นั้นไม่มีเครื่อง = ทุกเครื่องที่เปิดใช้ */
    public static function scannerSns(Employee $employee): array
    {
        // เครื่องที่ไม่ติดต่อมาเกิน 7 วัน = เครื่องเลิกใช้/เครื่องทดลอง ไม่นำมาตัดสิน
        $devices = Device::where('is_active', true)->where('last_seen_at', '>', now()->subDays(7))->get();
        $mine = $devices->where('site_id', $employee->site_id);

        return ($employee->site_id && $mine->isNotEmpty() ? $mine : $devices)->pluck('sn')->all();
    }

    /**
     * เครื่องสแกนขาดการติดต่อในวันนั้นหรือไม่ — สาเหตุ T03 เลือกได้เฉพาะตอนนี้
     * shortcut: ระบบไม่เก็บประวัติออนไลน์ของเครื่อง — วันนี้ดูสถานะปัจจุบัน, วันย้อนหลังดูว่าเครื่องไม่มีสแกนของใครเลยทั้งวัน; ต้องการแม่นระดับชั่วโมงให้เก็บ log สถานะเครื่อง
     */
    public static function scannerDown(Employee $employee, CarbonInterface $date): bool
    {
        $sns = self::scannerSns($employee);
        if (! $sns) {
            return true;   // ยังไม่ได้ลงทะเบียนเครื่องในระบบ ตัดสินไม่ได้ — ไม่ปิดทางพนักงาน
        }
        if ($date->isToday()) {
            return Device::whereIn('sn', $sns)->get()->contains(fn (Device $device) => ! $device->isOnline((int) config('hr.scanner_online_minutes')));
        }
        $working = AttendancePunch::whereIn('device_sn', $sns)->whereDate('punched_at', $date)->distinct()->pluck('device_sn');

        return count($sns) > $working->count();
    }

    /**
     * คัดกรอง "สแกนแล้วเครื่องไม่อ่าน" (T02): เข้าข่ายลืมสแกนเมื่อ
     *  - สแกนไม่ติดอยู่คนเดียว: คนอื่นสแกนเครื่องเดียวกันได้ในช่วง ±30 นาทีของจุดเวลานั้น หรือ
     *  - แจ้งเครื่องไม่อ่านติดต่อกัน: มีใบ T02 ของวันอื่นภายใน 7 วันก่อนหน้า
     */
    public function countsAsForgot(): bool
    {
        if ($this->cause !== 'T02') {
            return $this->cause === 'T01';
        }
        $at = CarbonImmutable::parse($this->work_date->format('Y-m-d').' '.$this->punch_time);
        $alone = AttendancePunch::whereIn('device_sn', self::scannerSns($this->employee))->where('pin', '!=', (string) $this->employee->scan_pin)
            ->whereBetween('punched_at', [$at->subMinutes(self::FORGOT_WINDOW_MINUTES), $at->addMinutes(self::FORGOT_WINDOW_MINUTES)])->exists();

        return $alone || self::where('employee_id', $this->employee_id)->where('cause', 'T02')->whereIn('status', ['pending', 'approved'])
            ->whereDate('work_date', '<', $this->work_date)->whereDate('work_date', '>=', $this->work_date->copy()->subDays(self::REPEAT_DAYS))->exists();
    }

    /** จำนวนครั้งลืมลงเวลา (จุดเวลา) ตั้งแต่วันที่กำหนด — ไม่นับใบที่ไม่อนุมัติ/ยกเลิก */
    public static function forgotCount(Employee $employee, CarbonInterface $from): int
    {
        return self::with('employee')->where('employee_id', $employee->id)->whereIn('cause', ['T01', 'T02'])->whereIn('status', ['pending', 'approved'])
            ->whereDate('work_date', '>=', $from)->get()->filter->countsAsForgot()->count();
    }

    public function punch(): BelongsTo
    {
        return $this->belongsTo(AttendancePunch::class, 'attendance_punch_id');
    }

    /**
     * ให้ punch แบบ manual ตรงกับสถานะคำขอ: อนุมัติ = มี punch, อย่างอื่น = ไม่มี — แล้วคำนวณวันนั้นใหม่
     * (ข้อมูลจากเครื่องสแกนไม่ถูกแตะ; punch manual ลบได้เพราะเกิดจากคำขอนี้เท่านั้น)
     */
    public function syncPunch(): void
    {
        $employee = $this->employee;

        if ($this->status === 'approved' && ! $this->attendance_punch_id && $employee?->scan_pin) {
            $punch = AttendancePunch::firstOrCreate(
                ['device_sn' => null, 'pin' => $employee->scan_pin, 'punched_at' => $this->work_date->format('Y-m-d').' '.$this->punch_time],
                ['source' => 'manual', 'status' => $this->direction === 'in' ? 0 : 1]
            );
            $this->forceFill(['attendance_punch_id' => $punch->id])->saveQuietly();
        } elseif ($this->status !== 'approved' && $this->attendance_punch_id) {
            $this->punch()->where('source', 'manual')->delete();
            $this->forceFill(['attendance_punch_id' => null])->saveQuietly();
        }

        if ($employee) {
            $date = CarbonImmutable::parse($this->work_date);
            app(AttendanceProcessor::class)->processRange($date, $date, collect([$employee]));
        }
    }
}
