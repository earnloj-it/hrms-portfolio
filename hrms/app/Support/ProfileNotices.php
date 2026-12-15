<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\EmployeeForm;
use App\Models\HrNotification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** เตือนแบบฟอร์มประวัติ (ข้อกำหนด 3.7): N57 กรอกไม่ครบ ทุก 3 วัน · N58 ใบอนุญาตใกล้หมดอายุ 30 และ 7 วัน — เรียกจาก schedule วันละครั้ง */
class ProfileNotices
{
    // shortcut: วันเปิดใช้ระบบและจำนวนวัน (PROFILE_DEADLINE 30, PROFILE_NEW_HIRE 7) เขียนตายตัว — ย้ายไป config('hr.rules') เมื่อ HR ต้องแก้เอง
    public const OPEN = '2027-01-01';

    /** N57: คนที่หมวดบังคับยังไม่ส่ง ได้เตือนทุก 3 วัน · พ้นกำหนดแล้วสรุปรายชื่อให้หัวหน้างานและ HR */
    public static function incomplete(): int
    {
        $open = CarbonImmutable::parse(self::OPEN);
        if (today()->lt($open)) {
            return 0;
        }
        $required = array_filter(EmployeeForm::FORMS['profile'], fn (array $def) => empty($def['optional']));
        $done = EmployeeForm::where('form', 'profile')->whereIn('status', ['submitted', 'verified'])->get(['employee_id', 'section'])->groupBy('employee_id');
        $round = intdiv((int) $open->diffInDays(today()), 3); // รอบละ 3 วัน = dedupe key
        $late = collect();
        $count = 0;
        foreach (Employee::whereNotNull('line_user_id')->where('status', '!=', 'resigned')->with('manager')->get() as $employee) {
            $missing = array_diff_key($required, $done->get($employee->id)?->pluck('section', 'section')->all() ?? []);
            if (! $missing || ! $employee->canUseLiff()) {
                continue;
            }
            $due = $open->addDays(30)->max($employee->start_date?->addDays(7) ?? $open);
            $count += (int) (bool) HrNotification::send($employee, 'N57', 'HR · แบบฟอร์มประวัติยังไม่ครบ',
                'ยังขาด: '.implode(', ', array_column($missing, 'label')).' · ครบกำหนด '.self::date($due),
                ['กรอกแบบฟอร์ม' => '/liff/me/profile'], key: "N57-{$round}-{$employee->id}");
            if (today()->gt($due)) {
                $late->push($employee);
            }
        }

        $list = fn (Collection $people) => $people->count().' คน: '.Str::limit($people->map->full_name->implode(', '), 300);
        foreach ($late->groupBy(fn (Employee $employee) => $employee->activeManager()?->id)->forget('') as $managerId => $team) {
            HrNotification::send(Employee::find($managerId), 'N57', 'HR · ลูกทีมยังกรอกประวัติไม่ครบ', 'พ้นกำหนดแล้ว '.$list($team), key: "N57-M-{$round}-{$managerId}");
        }
        foreach ($late->isNotEmpty() ? self::hr() : [] as $hr) {
            HrNotification::send($hr, 'N57', 'HR · แบบฟอร์มประวัติพ้นกำหนด', 'ยังกรอกไม่ครบ '.$list($late), key: "N57-HR-{$round}-{$hr->id}");
        }

        return $count;
    }

    /** N58: แจ้งพนักงานและ HR เมื่อใบอนุญาตเหลือไม่เกิน 30 วัน และอีกครั้งที่ 7 วัน */
    public static function licenses(): int
    {
        $count = 0;
        foreach (EmployeeForm::where(['form' => 'profile', 'section' => 'license'])->with('employee')->get() as $form) {
            foreach ($form->employee?->canUseLiff() ? $form->data ?? [] : [] as $i => $row) {
                $date = $row['expire_date'] ?? '';
                $days = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? (int) today()->diffInDays($date) : -1;
                if ($days < 0 || $days > 30) {
                    continue;
                }
                $key = 'N58-'.($days <= 7 ? 7 : 30)."-{$form->employee_id}-{$i}-{$date}";
                $body = trim(($row['kind'] ?? 'ใบอนุญาต').' '.($row['number'] ?? '')).' หมดอายุ '.self::date(CarbonImmutable::parse($date))." (อีก {$days} วัน)";
                $count += (int) (bool) HrNotification::send($form->employee, 'N58', 'HR · ใบอนุญาตใกล้หมดอายุ', $body.' · ต่ออายุแล้วแก้วันหมดอายุในแบบฟอร์มประวัติ', ['แก้ไขใบอนุญาต' => '/liff/me/profile/license'], key: $key);
                foreach (self::hr() as $hr) {
                    HrNotification::send($hr, 'N58', 'HR · ใบอนุญาตพนักงานใกล้หมดอายุ', $form->employee->full_name.' · '.$body, key: "{$key}-{$hr->id}");
                }
            }
        }

        return $count;
    }

    /** ฝ่ายบุคคลที่ผูกบัญชีเว็บกับพนักงาน */
    private static function hr(): Collection
    {
        return once(fn () => Employee::whereHas('user', fn ($q) => $q->where('is_active', true)->role(['hr_officer', ...User::HR_HEAD_ROLES]))->get()->filter->canUseLiff());
    }

    private static function date(CarbonImmutable $date): string
    {
        return $date->format('d/m/').($date->year + 543);
    }
}
