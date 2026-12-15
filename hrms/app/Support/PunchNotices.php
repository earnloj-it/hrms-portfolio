<?php

namespace App\Support;

use App\Models\AttendancePunch;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\HrNotification;
use App\Models\LeaveRequest;
use App\Models\OtRequest;
use App\Models\Shift;
use App\Models\TimeAdjustment;
use App\Services\AttendanceProcessor;
use App\Services\ScanSheet;
use App\Services\WorkSchedule;
use Carbon\CarbonImmutable;

/**
 * การ์ด LINE เรื่องลงเวลา: ลงเวลาผ่าน LINE สำเร็จ · เตือนไม่พบเวลาเข้า (N01) / ไม่ได้ลงกลับจากพักเที่ยง / ไม่พบเวลาออก (N03)
 * เตือนเฉพาะคนที่ข้อมูลเวลาเข้าระบบทันเหตุการณ์ (เครื่องสแกนเพิ่งส่งข้อมูล หรือลงเวลาผ่าน LINE เป็นหลัก) — ข้อมูลยังไม่มา = ไม่เตือน กันเตือนผิด
 */
class PunchNotices
{
    private const LABELS = ['in' => 'เข้างาน', 'lunch_out' => 'ออกพัก', 'lunch_in' => 'กลับเข้างาน', 'out' => 'ออกงาน'];

    private const SHORT = ['in' => 'เข้า', 'lunch_out' => 'ออกพัก', 'lunch_in' => 'กลับเข้า', 'out' => 'ออก'];

    // รูปแบบเนื้อหาการ์ด (n8n HR-NOTIFY วาดตามนี้): บรรทัดแรก = หัวข้อใหญ่ · บรรทัดที่มี tab = แถว "ป้าย<tab>ค่า" · บรรทัดธรรมดาถัดมา = หมายเหตุตัวเล็กท้ายการ์ด

    /** การ์ด "ลงเวลาสำเร็จ" หลังลงเวลาผ่าน LINE (ตัดสินใจ 10 ธ.ค. 2569: ไม่ส่งให้คนสแกนที่เครื่อง — โควตาข้อความ) */
    public static function success(Employee $employee, AttendancePunch $punch, string $place): void
    {
        $at = CarbonImmutable::parse($punch->punched_at);
        $points = app(ScanSheet::class)->points($employee, $at->startOfDay());
        $label = self::LABELS[array_search($at->format('H:i'), array_filter($points), true) ?: ($punch->status === 1 ? 'out' : 'in')];

        HrNotification::send($employee, 'N00', 'HR · ลงเวลาสำเร็จ', "{$label} {$at->format('H:i')}\n".self::rows($at, $place, $points), [], 'urgent');
    }

    /** แถวข้อมูลชุดเดียวกันทุกการ์ดลงเวลา: วันที่ / สถานที่ / เวลาของวันนี้ */
    private static function rows(CarbonImmutable $date, ?string $place, array $points): string
    {
        $today = collect(array_filter($points))->map(fn (string $time, string $point) => self::SHORT[$point].' '.$time)->implode(' · ');

        return "วันที่\t{$date->locale('th')->isoFormat('dd D MMM')} ".($date->year + 543)
            .($place ? "\nสถานที่\t{$place}" : '')
            ."\nวันนี้\t".($today ?: 'ยังไม่มีเวลา');
    }

    /** เรียกทุกนาที — ส่งเมื่อถึงเวลาเตือนของกะ และข้อมูลของคนนั้นมาถึงแล้ว (ภายในช่วง window_minutes) · คืนจำนวนที่เข้าคิว */
    public static function remind(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $rules = config('hr.punch_reminders');
        $date = $now->startOfDay();
        $due = fn (?string $time, int $after) => $time !== null
            && $now->between($at = $date->setTimeFromTimeString($time)->addMinutes($after), $at->addMinutes($rules['window_minutes']));
        $kinds = fn (Shift $shift) => array_keys(array_filter([
            'in' => $due($shift->start_time, $rules['in_after_minutes']),
            'lunch' => $due($shift->break_end, $rules['lunch_after_minutes']),
            'out' => $due($shift->end_time, $rules['out_after_minutes']),
        ]));
        // วันที่มีคำขอ OT: รออนุมัติ/รอยินยอม = ยังไม่เตือนออก · อนุมัติแล้ว = เตือนที่เวลาเลิก OT + out_after_minutes แทนเวลาเลิกกะ
        $ots = OtRequest::whereDate('work_date', $date)->whereIn('status', ['pending', 'consent', 'approved'])->get()->groupBy('employee_id');
        $otDue = fn ($mine) => ($ot = $mine->where('status', 'approved')->sortBy('end_time')->last()) && $due($ot->end_time, $rules['out_after_minutes']) ? $ot : null;
        // ไม่มีกะไหนหรือ OT ไหนถึงเวลาเตือน = จบ ไม่แตะตารางพนักงาน (งานนี้รันทุกนาที)
        if (! $rules['enabled'] || ! (Shift::all()->contains(fn (Shift $shift) => $kinds($shift) !== []) || $ots->contains(fn ($mine) => $otDue($mine) !== null))) {
            return 0;
        }

        $sent = 0;
        foreach (Employee::whereNotNull('line_user_id')->whereNotNull('scan_pin')->where('status', '!=', 'resigned')->with('department')->get() as $employee) {
            $shift = app(AttendanceProcessor::class)->shiftFor($employee);
            $mine = $ots->get($employee->id, collect());
            $ot = $otDue($mine);
            $todo = $shift ? [...array_diff($kinds($shift), $mine->isEmpty() ? [] : ['out']), ...($ot ? ['ot'] : [])] : [];
            if (! $todo || ! $employee->canUseLiff() || ! $employee->requiresScan()
                || app(WorkSchedule::class)->kind($employee, $date, $shift, Holiday::for($employee)->whereDate('date', $date)->exists()) !== 'work'
                // shortcut: มีใบลาวันนี้ (รวมลาครึ่งวัน/รออนุมัติ) = ไม่เตือนทั้งวัน, แยกเช้า-บ่ายเมื่อมีคนขอ
                || LeaveRequest::where('employee_id', $employee->id)->whereIn('status', ['pending', 'approved'])->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->exists()
                || ! self::live($employee, $now, $rules['fresh_minutes'])) {
                continue;
            }
            $points = app(ScanSheet::class)->points($employee, $date);
            foreach ($todo as $kind) {
                $sent += self::card($employee, $kind, $points, $date, $ot) ? 1 : 0;
            }
        }

        return $sent;
    }

    /** ข้อมูลเวลาของคนนี้มาทันเหตุการณ์หรือไม่: เครื่องสแกนของเขาเพิ่งส่งข้อมูล หรือเขาลงเวลาผ่าน LINE เป็นหลัก (ครั้งล่าสุดเป็น GPS) */
    private static function live(Employee $employee, CarbonImmutable $now, int $minutes): bool
    {
        return Device::whereIn('sn', TimeAdjustment::scannerSns($employee))->where('last_seen_at', '>=', $now->subMinutes($minutes))->exists()
            || AttendancePunch::where('pin', $employee->scan_pin)->latest('punched_at')->value('source') === 'gps';
    }

    /** @param array{in: ?string, lunch_out: ?string, lunch_in: ?string, out: ?string} $points */
    private static function card(Employee $employee, string $kind, array $points, CarbonImmutable $date, ?OtRequest $ot = null): bool
    {
        [$missing, $code, $headline, $hint] = match ($kind) {
            'in' => [$points['in'] === null, 'N01', 'ยังไม่พบเวลาเข้างาน', 'ถ้าลืมลงเวลา ยื่นใบบันทึกเวลาได้เลย'],
            'lunch' => [$points['lunch_out'] !== null && $points['lunch_in'] === null && $points['out'] === null, 'N01', 'ยังไม่ลงเวลากลับเข้างาน',
                'ถ้ากลับมาแล้ว ลงเวลาตอนนี้ได้เลย ถ้าลืม ยื่นใบบันทึกเวลา'],
            'out' => [$points['in'] !== null && $points['out'] === null, 'N03', 'ยังไม่พบเวลาออกงาน', 'ถ้าลืมลงเวลา ยื่นใบบันทึกเวลาได้เลย'],
            // สแกนสุดท้ายยังอยู่แถวเวลาเริ่ม OT (สแกนจุดเลิกกะ) = ยังไม่ได้สแกนเลิก OT
            'ot' => [$points['in'] !== null && ($points['out'] === null || $points['out'] <= CarbonImmutable::parse($ot->start_time)->addMinutes(10)->format('H:i')),
                'N03', 'ยังไม่พบเวลาเลิก OT', 'ถ้าลืมลงเวลา ยื่นใบบันทึกเวลาได้เลย'],
        };
        $rows = self::rows($date, $employee->site?->name, $points).($ot && $kind === 'ot' ? "\nOT ที่อนุมัติ\t".substr($ot->start_time, 0, 5).'–'.substr($ot->end_time, 0, 5) : '');

        return $missing && HrNotification::send($employee, $code, 'HR · เตือนลงเวลา', "{$headline}\n{$rows}\n{$hint}",
            ['ยื่นใบบันทึกเวลา' => '/liff/time/adjust?work_date='.$date->toDateString(), 'ดูเวลาวันนี้' => '/liff/time'], 'urgent', "punch-{$kind}-{$employee->id}-{$date->toDateString()}") !== null;
    }
}
