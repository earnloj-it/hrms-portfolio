<?php

namespace App\Services;

use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\OtRequest;
use App\Models\ScanCheck;
use App\Models\Shift;
use App\Models\Site;
use App\Support\ApprovalNotices;
use App\Support\HrRules;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * punch ดิบ → สรุปรายวัน (attendance_days) ตามกติกา LegacyHR (docs/02-legacyhr-payroll-config.md)
 *  - สแกนซ้ำห่างกันไม่เกิน DUP_WINDOW นับครั้งเดียว (S1: 1 นาทีตาม LegacyHR — ผู้ใช้ไม่เปลี่ยนเป็น 3 นาทีตามข้อกำหนด 4.6)
 *  - S2–S6 (สแกนเดินผ่าน / พักกลางวัน / ยืนยัน OT) ดู ScanRules
 *  - วันทำงาน: ไม่สแกน = ขาด 1 วัน | สแกนครั้งเดียว หรือขาดสแกนพักกลางวันจุดใดจุดหนึ่ง = "สแกนไม่ครบ" ตัดขาดครึ่งวัน | เข้า = แรกสุด / ออก = ท้ายสุด
 *  - สาย = นาทีหลังเวลาเข้ากะ (+ grace ของกะ, LegacyHR = 0 เริ่มนับทันที) — ไม่หักเงินอัตโนมัติ
 *  - วันนี้ยังไม่จบวัน → ไม่ตัดสินขาด/ไม่ครบ (status = pending)
 *  - ใบลาที่อนุมัติแล้วหักล้างขาดงาน: เต็มวัน → status leave | ครึ่งเช้า → ไม่นับสาย | ครึ่งบ่าย → ไม่นับออกก่อน
 *  - OT นับเฉพาะที่มีใบขออนุมัติแล้ว (LegacyHR "ป้องกันการเลือกโอที"): นาทีจริง = ช่วงที่ขอ ∩ ช่วงสแกนเข้า–ออก
 *  - พนักงานขับรถ: OT เช้าบันทึกเองจากสแกน (driverMorning) · OT เย็นที่ฝ่ายจัดซื้อสั่ง เลือกผู้อนุมัติหลังสแกนออก (assignDriverApprover)
 * ยังไม่รองรับ: กะข้ามคืน / OT ข้ามเที่ยงคืน — วันที่ล็อกงวดแล้วจะไม่ถูกคำนวณทับ
 */
class AttendanceProcessor
{
    private ?Shift $defaultShift = null;

    private bool $defaultShiftLoaded = false;

    /** @return int จำนวนแถว attendance_days ที่คำนวณ */
    public function processRange(CarbonInterface $from, CarbonInterface $to, ?Collection $employees = null): int
    {
        $from = CarbonImmutable::parse($from)->startOfDay();
        $to = CarbonImmutable::parse($to)->startOfDay()->min(CarbonImmutable::today());

        $employees ??= Employee::whereNotNull('scan_pin')->with('department', 'position')->get();
        $holidays = Holiday::whereBetween('date', [$from, $to])->get();

        app(WorkSchedule::class)->preload($employees->pluck('id'), $from, $to);
        $count = 0;
        foreach ($employees as $employee) {
            for ($date = $from; $date->lte($to); $date = $date->addDay()) {
                $isHoliday = $holidays->contains(fn (Holiday $h) => $h->date->isSameDay($date) && $h->appliesTo($employee));
                $count += $this->processDay($employee, $date, $isHoliday) ? 1 : 0;
            }
        }

        return $count;
    }

    public function processDay(Employee $employee, CarbonImmutable $date, ?bool $isHoliday = null): ?AttendanceDay
    {
        $shift = $this->shiftFor($employee);
        if (! $shift || ! $employee->scan_pin || ! $this->isEmployedOn($employee, $date)) {
            return null;
        }

        // whereDate: sqlite (เทสต์) เก็บ date เป็น "Y-m-d 00:00:00" — เทียบ string ตรง ๆ จะหาไม่เจอแล้ว insert ซ้ำ
        $day = AttendanceDay::where('employee_id', $employee->id)->whereDate('work_date', $date)->first()
            ?? new AttendanceDay(['employee_id' => $employee->id, 'work_date' => $date->toDateString()]);
        if ($day->is_locked) {
            return null;
        }

        $isHoliday ??= Holiday::for($employee)->whereDate('date', $date)->exists();
        $dayType = ['work' => 'workday', 'off' => 'weekly_off', 'holiday' => 'holiday'][app(WorkSchedule::class)->kind($employee, $date, $shift, $isHoliday)];

        $punches = app(ScanRules::class)->filter($employee, $date, $shift, $this->distinctPunches($employee->scan_pin, $date));
        $firstIn = $punches->first();
        $lastOut = $punches->count() >= 2 ? $punches->last() : null;

        $shiftStart = $date->setTimeFromTimeString($shift->start_time);
        $shiftEnd = $date->setTimeFromTimeString($shift->end_time);

        $late = $early = $worked = 0;
        $absentDays = 0.0;

        if ($lastOut) {
            $worked = $this->workedMinutes($firstIn, $lastOut, $shift, $date);
        }

        $leave = $dayType === 'workday' ? $this->approvedLeave($employee, $date) : null;
        $part = $leave?->day_part;
        // full = ทั้งวัน | am/pm = ครึ่งวัน | hour = รายชั่วโมง (ประวัติจาก LegacyHR: days เป็นเศษของวัน เช่น 0.125 = 1 ชม.)
        $leaveDays = match (true) {
            ! $leave => 0.0,
            $part === 'full' => 1.0,
            $part === 'hour' => (float) min(1.0, $leave->days),
            default => 0.5,
        };

        if ($dayType !== 'workday') {
            $status = $dayType === 'holiday' ? 'holiday' : 'off';
        } elseif ($leaveDays >= 1.0) {
            $status = 'leave';
        } elseif (! $employee->requiresScan()) {
            // หน่วยงานไม่ต้องสแกนนิ้ว (ฝ่ายบริหาร): วันทำงานนับว่ามาปกติ (เวลาสแกนถ้ามีเก็บไว้ดูได้ แต่ไม่คิดสาย/ขาด/ออกก่อน)
            $status = 'present';
        } elseif ($date->isToday() && $punches->count() < 2) {
            $status = 'pending';
            $late = $firstIn ? $this->lateMinutes($firstIn, $shiftStart, $shift) : 0;
        } elseif ($punches->isEmpty()) {
            $status = 'absent';
            $absentDays = 1.0;
        } elseif (! $lastOut) {
            $status = 'incomplete';
            $absentDays = 0.5;
            $late = $this->lateMinutes($firstIn, $shiftStart, $shift);
        } else {
            $late = $this->lateMinutes($firstIn, $shiftStart, $shift);
            $early = $lastOut->lt($shiftEnd) ? (int) $lastOut->diffInMinutes($shiftEnd) : 0;
            $status = $late > 0 ? 'late' : 'present';
            if (! $leave && ! $date->isToday() && $this->missedLunch($employee, $date, $shift, $punches)) {
                $status = 'incomplete';
                $absentDays = 0.5;
            }
        }

        if ($part === 'hour') {
            // ลารายชั่วโมง: ชั่วโมงที่ลาหักล้างนาทีสายก่อน ที่เหลือหักล้างนาทีออกก่อน
            $excused = (int) round($leaveDays * (int) HrRules::value('pay_hours_per_day') * 60);
            $fromLate = min($late, $excused);
            $late -= $fromLate;
            $early = max(0, $early - ($excused - $fromLate));
            if ($status === 'late' && $late === 0) {
                $status = 'present';
            }
        } elseif ($leave && $part !== 'full') {
            // ลาครึ่งวัน: หักล้างขาดงานครึ่งวัน และไม่นับสาย (ลาเช้า) / ออกก่อน (ลาบ่าย)
            $absentDays = max(0.0, $absentDays - 0.5);
            $leave->day_part === 'am' ? $late = 0 : $early = 0;
            if (in_array($status, ['absent', 'incomplete'], true) && $absentDays === 0.0) {
                $status = 'leave';
            } elseif ($status === 'late' && $late === 0) {
                $status = 'present';
            }
        }

        $this->driverMorning($employee, $date, $dayType, $shift, $punches, $lastOut);
        $day->fill([
            'shift_id' => $shift->id,
            'day_type' => $dayType,
            'status' => $status,
            'first_in' => $firstIn,
            'last_out' => $lastOut,
            'punch_count' => $punches->count(),
            'late_minutes' => $late,
            'early_leave_minutes' => $early,
            'worked_minutes' => $worked,
            'absent_days' => $absentDays,
            'leave_days' => $leaveDays,
            'leave_type_id' => $leave?->leave_type_id,
            'ot_minutes' => $ot = $this->applyOvertime($employee, $date, $firstIn, $lastOut),
            'computed_at' => now(),
        ])->save();
        app(ScanRules::class)->overtime($employee, $date, $shift, $lastOut, $ot);
        $this->assignDriverApprover($employee, $date, $lastOut);

        return $day;
    }

    public function shiftFor(Employee $employee): ?Shift
    {
        return $employee->shift ?? $this->defaultShift();
    }

    private function approvedLeave(Employee $employee, CarbonImmutable $date): ?LeaveRequest
    {
        return LeaveRequest::where('employee_id', $employee->id)->where('status', 'approved')
            ->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)
            ->first();
    }

    /** เติม actual_minutes ให้ใบ OT ที่อนุมัติแล้วของวันนั้น และคืนยอดรวมนาที OT */
    private function applyOvertime(Employee $employee, CarbonImmutable $date, ?CarbonImmutable $in, ?CarbonImmutable $out): int
    {
        $total = 0;
        $requests = OtRequest::where('employee_id', $employee->id)->where('status', 'approved')->whereDate('work_date', $date)->get();

        foreach ($requests as $request) {
            $actual = $in && $out
                ? $this->overlap($in, $out, $date->setTimeFromTimeString($request->start_time), $date->setTimeFromTimeString($request->end_time))
                : 0;
            $request->forceFill(['actual_minutes' => $actual])->saveQuietly();
            $total += $actual;
        }

        return $total;
    }

    /**
     * OT ช่วงเช้าพนักงานขับรถ (ข้อกำหนด 4.7) ไม่ต้องยื่นขอ — ผ่านครบบันทึกใบ OT อนุมัติแล้ว 07:00–08:00 ไม่ผ่านลบใบเดิม (คำนวณซ้ำได้)
     *   D1 ตำแหน่งพนักงานขับรถ · D2 ทำงานครบ DRV_AM_TENURE วัน · D3 สแกนแรก 05:00–06:59 เครื่องไหนก็ได้ (ผู้ใช้กำหนด)
     *   D4 สแกนอีกครั้งก่อน 08:00 (ยังไม่รู้ว่าเครื่องไหนเป็นของไซต์ จึงนับทุกเครื่อง) · D5 สแกนเลิกงาน (ช่วงจุดเลิกกะ หรือหลังจากนั้น)
     *
     * @param  Collection<int, CarbonImmutable>  $punches
     */
    private function driverMorning(Employee $employee, CarbonImmutable $date, string $dayType, Shift $shift, Collection $punches, ?CarbonImmutable $lastOut): void
    {
        if (! $employee->isDriver()) {
            return;
        }
        $first = $punches->first();
        $pass = $dayType === 'workday'
            && $employee->start_date && $date->gte($employee->start_date->startOfDay()->addDays((int) HrRules::value('drv_am_tenure_days', $date)))
            && $first && $first->between($date->setTime(5, 0), $date->setTime(6, 59, 59))
            && $punches->slice(1)->contains(fn (CarbonImmutable $at) => $at->lt($date->setTime(8, 0)))
            && $lastOut && $lastOut->gte($date->setTimeFromTimeString($shift->end_time)->subMinutes((int) HrRules::value('scan_tolerance_minutes', $date)));
        $existing = OtRequest::where('employee_id', $employee->id)->whereDate('work_date', $date)->where('kind', OtRequest::DRIVER_AM)->first();

        if (! $pass) {
            $existing?->delete();
        } elseif (! $existing) {
            // สร้างพร้อมสถานะ approved ในครั้งเดียว — ไม่ส่งการ์ดรออนุมัติ
            (new OtRequest([
                'employee_id' => $employee->id, 'work_date' => $date->toDateString(), 'start_time' => '07:00', 'end_time' => '08:00',
                'rate' => 1.5, 'requested_minutes' => 60, 'reason' => 'OT ช่วงเช้าพนักงานขับรถ (สแกนก่อน 07:00)', 'kind' => OtRequest::DRIVER_AM,
            ]))->forceFill(['status' => 'approved', 'decided_at' => now()])->save();
        }
    }

    /**
     * OT เย็นที่ฝ่ายจัดซื้อสั่งให้คนขับ: หลังสแกนออก (จบวัน หรือเลยเวลาสิ้นสุด OT 1 ชม.) ผู้อนุมัติ = PM ของไซต์ที่เครื่องสแกนครั้งสุดท้ายผูกไว้
     * ไม่ใช่ไซต์ / ไซต์ไม่มี PM / PM ไม่มี LINE → หัวหน้าตามสายงาน (ผู้ใช้กำหนด 14 ธ.ค. 2569)
     */
    private function assignDriverApprover(Employee $employee, CarbonImmutable $date, ?CarbonImmutable $lastOut): void
    {
        $requests = OtRequest::where('employee_id', $employee->id)->whereDate('work_date', $date)->where('kind', OtRequest::DRIVER_PM)
            ->where('status', 'pending')->whereNull('approver_employee_id')->get();
        foreach ($requests as $ot) {
            if ($date->gte(CarbonImmutable::today()) && now()->lt($date->setTimeFromTimeString($ot->end_time)->addHour())) {
                continue;
            }
            $sn = $lastOut ? AttendancePunch::where('pin', $employee->scan_pin)->where('punched_at', $lastOut->format('Y-m-d H:i:s'))->value('device_sn') : null;
            $site = $sn ? (Device::where('sn', $sn)->first()?->site ?? $this->siteFromLegacyhrDevice($sn)) : null;
            $pm = $site?->pm;
            $approver = $pm && $pm->id !== $employee->id && $pm->canUseLiff() ? $pm : $employee->activeManager();
            if (! $approver) {
                continue; // ไม่มีใครอนุมัติใน LINE ได้ — ฝ่ายบุคคลอนุมัติแทนที่เว็บ
            }
            $ot->forceFill(['approver_employee_id' => $approver->id])->saveQuietly();
            $where = $lastOut ? 'สแกนออก '.$lastOut->format('H:i').($approver->is($pm) ? " ที่ {$site->name}" : '') : 'ไม่พบสแกนออก';
            ApprovalNotices::card($ot, $approver, "รออนุมัติ ({$where})");
        }
    }

    /**
     * ยังไม่มีเครื่องสแกนในระบบจริง — เครื่องจาก LegacyHR ("HS-delta") จับกับไซต์ก่อสร้างที่ชื่อมีคำนั้น (Delta)
     * shortcut: จับด้วยชื่อ เครื่องที่ชื่อไม่ตรงไซต์ (store, office, branch, เลขเครื่อง) = ไม่ใช่ไซต์ → เมื่อติดเครื่องจริงให้ผูกที่หน้าเครื่องสแกน
     */
    private function siteFromLegacyhrDevice(string $sn): ?Site
    {
        $name = mb_strtolower(mb_substr($sn, 3));
        if (! str_starts_with($sn, 'HS-') || mb_strlen($name) < 4 || $name === 'unknown') {
            return null;
        }

        return Site::where('type', 'site')->whereRaw('LOWER(name) LIKE ?', ['%'.$name.'%'])->orderBy('code')->first();
    }

    /**
     * เวลาสแกนของวันนั้น เรียงเวลา ตัดครั้งที่ห่างจากครั้งก่อนน้อยกว่า DUP_WINDOW (S1)
     *
     * @return Collection<int, array{at: CarbonImmutable, face: bool}>
     */
    private function distinctPunches(string $pin, CarbonImmutable $date): Collection
    {
        $window = (int) HrRules::value('dup_window_minutes', $date) * 60;
        $distinct = collect();
        $previous = null;

        AttendancePunch::where('pin', $pin)
            ->whereBetween('punched_at', [$date->startOfDay(), $date->endOfDay()])
            ->orderBy('punched_at')
            ->get(['punched_at', 'verify_type'])
            ->each(function (AttendancePunch $punch) use (&$previous, $distinct, $window) {
                $at = CarbonImmutable::parse($punch->punched_at);
                if ($previous === null || $previous->diffInSeconds($at) >= $window) {
                    $distinct->push(['at' => $at, 'face' => (int) $punch->verify_type === 15]); // ZKTeco verify 15 = ใบหน้า
                }
                $previous = $at;
            });

        return $distinct;
    }

    /**
     * ขาดสแกนจุดพักกลางวัน (ออกพัก หรือ กลับเข้า) จุดใดจุดหนึ่ง = สแกนไม่ครบ ขาดครึ่งวัน (ผู้ใช้กำหนด 14 ธ.ค. 2569)
     * จุดละ ±SCAN_TOLERANCE ไม่นับสแกนแรก/สุดท้ายของวัน (เข้า/ออกงาน) · S3 ที่ยืนยันว่าอยู่ในที่ทำงานแล้วนับครบ (ข้อกำหนด 4.6)
     *
     * @param  Collection<int, CarbonImmutable>  $punches
     */
    private function missedLunch(Employee $employee, CarbonImmutable $date, Shift $shift, Collection $punches): bool
    {
        if (! HrRules::value('lunch_scan_required', $date) || ! $shift->break_start || ! $shift->break_end) {
            return false;
        }
        $tolerance = (int) HrRules::value('scan_tolerance_minutes', $date);
        $near = fn (CarbonImmutable $at, string $time) => abs($date->setTimeFromTimeString($time)->diffInMinutes($at)) <= $tolerance;
        $inner = $punches->slice(1, max(0, $punches->count() - 2));
        $out = $inner->first(fn (CarbonImmutable $at) => $near($at, $shift->break_start));
        $back = $out ? $inner->first(fn (CarbonImmutable $at) => $at->gt($out) && $near($at, $shift->break_end)) : null;

        return ! $back && ! ScanCheck::where('employee_id', $employee->id)->whereDate('work_date', $date)->where('rule', 'S3')->where('status', 'yes')->exists();
    }

    private function lateMinutes(CarbonImmutable $firstIn, CarbonImmutable $shiftStart, Shift $shift): int
    {
        $threshold = $shiftStart->addMinutes($shift->late_grace_minutes);

        // เกิน grace แล้วนับย้อนจากเวลาเข้ากะจริง (ไม่ใช่นับจากหลัง grace)
        return $firstIn->gt($threshold) ? (int) $shiftStart->diffInMinutes($firstIn) : 0;
    }

    /** นาทีทำงานจริง = ช่วง (เข้า..ออก) ที่ซ้อนกับเวลากะ หักช่วงพักที่ซ้อน */
    private function workedMinutes(CarbonImmutable $in, CarbonImmutable $out, Shift $shift, CarbonImmutable $date): int
    {
        $minutes = $this->overlap($in, $out, $date->setTimeFromTimeString($shift->start_time), $date->setTimeFromTimeString($shift->end_time));

        if ($shift->break_start && $shift->break_end) {
            $minutes -= $this->overlap($in, $out, $date->setTimeFromTimeString($shift->break_start), $date->setTimeFromTimeString($shift->break_end));
        }

        return max(0, $minutes);
    }

    private function overlap(CarbonImmutable $aStart, CarbonImmutable $aEnd, CarbonImmutable $bStart, CarbonImmutable $bEnd): int
    {
        $start = $aStart->max($bStart);
        $end = $aEnd->min($bEnd);

        return $end->gt($start) ? (int) $start->diffInMinutes($end) : 0;
    }

    private function isEmployedOn(Employee $employee, CarbonImmutable $date): bool
    {
        return (! $employee->start_date || $date->gte($employee->start_date->startOfDay()))
            && (! $employee->end_date || $date->lte($employee->end_date->startOfDay()));
    }

    private function defaultShift(): ?Shift
    {
        if (! $this->defaultShiftLoaded) {
            $this->defaultShift = Shift::where('is_default', true)->where('is_active', true)->first();
            $this->defaultShiftLoaded = true;
        }

        return $this->defaultShift;
    }
}
