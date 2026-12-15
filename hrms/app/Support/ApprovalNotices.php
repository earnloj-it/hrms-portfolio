<?php

namespace App\Support;

use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\HrNotification;
use App\Models\LeaveRequest;
use App\Models\OtRequest;
use App\Models\TimeAdjustment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * แจ้งเตือนของคำขอที่ต้องอนุมัติ (ข้อกำหนด 7.2, 8.2–8.3) — เรียกจาก event ของ IsApprovable จึงครอบทั้งเว็บและ LINE
 *   ยื่น → ผู้อนุมัติลำดับ 1 (N15 / N05 / N47) · ลำดับ 1 ผ่าน → ลำดับ 2 (กรรมการ หรือหัวหน้าฝ่ายบุคคล) · ผล → พนักงาน (N19 / N07 / N48)
 *   ค้าง 4 / 24 / 48 ชม. หลังถึงลำดับนั้น → remind() ทุกชั่วโมง (ใบลา + ใบบันทึกเวลา) · ผู้อนุมัติที่พ้นสภาพแล้ว → ข้ามไปหัวหน้าชั้นถัดไป
 * สำเนาถึง HR ไม่ส่ง LINE (แผนน้องเอซ ข้อ 3.6) — ส่งเฉพาะเมื่อหัวหน้าฝ่ายบุคคลเป็นผู้อนุมัติเอง
 */
class ApprovalNotices
{
    // kind => [ชื่อ, รหัสรออนุมัติ, รหัสเตือนค้าง, รหัสผล]
    private const CODES = [
        LeaveRequest::class => ['ใบลา', 'N15', 'N17', 'N19'],
        TimeAdjustment::class => ['ใบบันทึกเวลา', 'N05', 'N06', 'N07'],
        OtRequest::class => ['คำขอ OT', 'N47', 'N47', 'N48'],
    ];

    public static function created(Model $request): void
    {
        // status ว่าง = ใช้ค่าเริ่มต้นของตาราง (pending) · นำเข้าจาก LegacyHR ไม่แจ้ง
        if (($request->status ?? 'pending') === 'pending' && $request->getAttribute('source') === null) {
            self::card($request, $request->employee?->activeManager(), 'รออนุมัติ');
        }
    }

    /** ผู้อนุมัติลำดับ 2 ที่ต้องได้การ์ด: กรรมการที่กำกับ หรือหัวหน้าฝ่ายบุคคลทุกคนที่ผูกบัญชีเว็บกับพนักงาน */
    public static function secondApprovers(Model $request): Collection
    {
        if ($director = $request->secondDirectorId()) {
            return Employee::whereKey($director)->get()->filter->canUseLiff();
        }

        return Employee::whereHas('user', fn ($q) => $q->where('is_active', true)->role(User::HR_HEAD_ROLES))
            ->whereKeyNot($request->employee_id)->with('user')->get()
            ->filter(fn (Employee $hr) => $hr->canUseLiff() && $request->isSecondEmployee($hr))->values();
    }

    public static function updated(Model $request): void
    {
        [$label, , , $result] = self::CODES[$request::class];
        if ($request->wasChanged('status') && in_array($request->status, ['approved', 'rejected'], true)) {
            $text = $request->status === 'approved' ? 'อนุมัติแล้ว' : 'ไม่อนุมัติ'.($request->decision_note ? " — {$request->decision_note}" : '');
            HrNotification::send($request->employee, $result, "HR · {$label}{$text}", self::summary($request), ['ดูรายการ' => '/liff/me/history']);
        } elseif ($request->wasChanged('approved1_at') && $request->awaitsSecond()) {
            self::secondApprovers($request)->each(fn (Employee $to) => self::card($request, $to, 'ผ่านลำดับ 1 รออนุมัติลำดับ 2'));
        }
    }

    /** เตือนค้าง 4 / 24 ชม. และยกระดับที่ 48 ชม. (ตาราง 7.2) — แต่ละขั้นส่งครั้งเดียว */
    public static function remind(): int
    {
        $count = 0;
        foreach ([LeaveRequest::class, TimeAdjustment::class] as $model) {
            [$label, , $code] = self::CODES[$model];
            $model::where('status', 'pending')->when($model === LeaveRequest::class, fn ($q) => $q->whereNull('source'))->with('employee.manager.manager', 'employee.director')->each(function (Model $request) use ($label, $code, &$count) {
                $stage = $request->awaitsSecond() ? 2 : 1;
                $since = $stage === 2 ? $request->approved1_at : $request->created_at;
                // shortcut: นับชั่วโมงตามนาฬิกา ไม่ใช่ชั่วโมงทำงาน — n8n เลื่อนระดับปกติที่ตกนอก 08:00–18:00 ไปเช้าวันทำงานถัดไปให้แล้ว
                $hours = $since->diffInHours(now());
                $approvers = $stage === 2 ? self::secondApprovers($request) : collect([$request->employee->activeManager()]);
                $page = self::page($request, $stage);
                $key = fn (int $h) => class_basename($request)."-{$request->id}-s{$stage}-{$h}h";
                $summary = self::summary($request);

                foreach ($approvers as $approver) {
                    // หลายคน (หัวหน้าฝ่ายบุคคล) → key แยกต่อคน ไม่งั้นคนที่สองถูกนับว่าส่งแล้ว
                    $to = $approvers->count() > 1 ? "-e{$approver?->id}" : '';
                    if ($hours >= 4) {
                        $count += (int) (bool) HrNotification::send($approver, $code, "HR · {$label}ค้างอนุมัติ 4 ชม.", $summary, ['อนุมัติ' => $page], key: $key(4).$to);
                    }
                    if ($hours >= 24) {
                        $count += (int) (bool) HrNotification::send($approver, $code, "HR · {$label}ค้างอนุมัติ 24 ชม.", $summary, ['อนุมัติ' => $page], key: $key(24).$to);
                    }
                }
                if ($hours >= 24) {
                    $count += (int) (bool) HrNotification::send($request->employee, $code, "HR · {$label}ของคุณยังรออนุมัติ", $summary, ['ดูรายการ' => '/liff/me/history'], key: $key(24).'-owner');
                }
                if ($hours >= 48) {
                    // ลำดับ 1: ผู้บังคับบัญชาถัดไปอนุมัติแทนได้อยู่แล้ว (stageFor นับทุกชั้นในสายงาน) · ลำดับ 2 ค้างที่กรรมการ: HR ดูที่งานค้างบนเว็บ
                    $next = $stage === 1 ? $request->employee->activeManager()?->activeManager() : null;
                    $count += (int) (bool) HrNotification::send($next, $code, "HR · ด่วน {$label}ค้างเกิน 48 ชม. อนุมัติแทนได้", $summary, ['อนุมัติ' => '/liff/approve'], 'urgent', $key(48));
                }
            });
        }

        return $count;
    }

    /** ข้อกำหนด 4.5: คำขอ OT ของวันนี้ที่ยังค้าง เตือนหัวหน้างานซ้ำ 16:40 (ก่อนเลิกงาน) */
    public static function otReminder(): int
    {
        // OT เย็นคนขับที่ฝ่ายจัดซื้อสั่ง อนุมัติหลังสแกนออก ไม่เตือนหัวหน้างาน
        return OtRequest::where('status', 'pending')->whereDate('work_date', today())->where(fn ($q) => $q->whereNull('kind')->orWhere('kind', '!=', OtRequest::DRIVER_PM))
            ->with('employee.manager.manager')->get()
            ->filter(fn (OtRequest $ot) => HrNotification::send($ot->employee?->activeManager(), 'N47', 'HR · คำขอ OT วันนี้ยังรออนุมัติ', self::summary($ot), ['อนุมัติ' => '/liff/approve'], 'urgent', "OtRequest-{$ot->id}-1640"))
            ->count();
    }

    /**
     * N13 (ข้อกำหนด 4.5): ลูกทีมสแกนออกเกินเวลาเลิกกะ 60 นาทีโดยไม่มี OT อนุมัติ → แจ้งหัวหน้างานวันถัดไป การ์ดเดียวต่อหัวหน้าต่อวัน
     * ย้อนดู 3 วัน เพราะข้อมูลสแกนบางไซต์เข้าช้า (กุญแจกันซ้ำทำให้ไม่ส่งซ้ำ)
     */
    public static function unapprovedOvertime(): int
    {
        $days = AttendanceDay::whereDate('work_date', '>=', today()->subDays(3))->whereDate('work_date', '<', today())
            ->whereNotNull('last_out')->whereNotNull('shift_id')->where('ot_minutes', 0)->with('shift', 'employee.manager.manager')->get()
            ->filter(fn (AttendanceDay $day) => $day->employee && $day->last_out->gt(CarbonImmutable::parse($day->work_date)->setTimeFromTimeString($day->shift->end_time)->addMinutes(60))
                && ! OtRequest::where('employee_id', $day->employee_id)->whereDate('work_date', $day->work_date)->where('status', 'approved')->exists());

        return $days->groupBy(fn (AttendanceDay $day) => $day->employee->activeManager()?->id.'|'.$day->work_date->toDateString())
            ->filter(function ($group, string $key) {
                $date = CarbonImmutable::parse($group->first()->work_date);
                $people = $group->map(fn (AttendanceDay $day) => "{$day->employee->full_name}\tออก {$day->last_out->format('H:i')}")->implode("\n");

                return HrNotification::send($group->first()->employee->activeManager(), 'N13', 'HR · ออกงานเกินเวลา ไม่มี OT อนุมัติ',
                    "ทีมของคุณ {$group->count()} คน\nวันที่\t".ThaiDate::day($date)."\n{$people}\nเวลาหลังเลิกงานไม่นับเป็น OT ถ้าเป็นงานจริง ให้สร้างคำขอ OT ล่วงหน้า",
                    ['ดูหน้าอนุมัติ' => '/liff/approve'], 'normal', "n13-{$key}");
            })->count();
    }

    public static function card(Model $request, ?Employee $approver, string $what): void
    {
        [$label, $code] = self::CODES[$request::class];
        // ข้อ 8.3 N15: ลากิจฉุกเฉินและลาป่วยระดับด่วน · N47 OT ระดับด่วน
        $urgent = $request instanceof OtRequest || ($request instanceof LeaveRequest && in_array($request->leaveType?->code, config('hr.urgent_leave_codes'), true));
        $page = self::page($request, $request->awaitsSecond() ? 2 : 1);
        HrNotification::send($approver, $code, "HR · {$label}{$what}", self::summary($request), ['อนุมัติ' => $page], $urgent ? 'urgent' : 'normal');
    }

    /** ลำดับ 2 ของหัวหน้าฝ่ายบุคคลอยู่หน้า "งาน HR" ใน LINE ส่วนอื่นอยู่หน้า "อนุมัติ" */
    private static function page(Model $request, int $stage): string
    {
        return $stage === 2 && ! $request->secondDirectorId() ? '/liff/hr' : '/liff/approve';
    }

    /** ชื่อ + ประเภท + วันที่ — ไม่ใส่อาการ/เหตุผลการลา (ข้อ 8.8) */
    private static function summary(Model $request): string
    {
        [$from, $to] = $request->dateRange();
        $day = fn ($date) => ThaiDate::day(CarbonImmutable::parse($date));
        $dates = $day($from).($from->isSameDay($to) ? '' : ' – '.$day($to));
        $type = $request instanceof LeaveRequest ? ' · '.$request->leaveType?->name : '';

        return "{$request->employee?->full_name}{$type} · {$dates}";
    }
}
