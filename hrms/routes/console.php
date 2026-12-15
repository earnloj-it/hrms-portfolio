<?php

use App\Models\Announcement;
use App\Models\AttendancePunch;
use App\Models\EmployeeFace;
use App\Models\Employee;
use App\Models\EmployeeForm;
use App\Models\HrNotification;
use App\Services\AttendanceProcessor;
use App\Services\LateService;
use App\Services\Offboarding;
use App\Services\ScanRules;
use App\Support\ApprovalNotices;
use App\Support\HrRules;
use App\Support\PunchNotices;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

// โฮสต์ปิด proc_open → ใช้ Schedule::call (รันใน process เดียวกับ schedule:run) ห้ามใช้ ->command()/->exec()

// ระหว่างวัน: อัปเดตสรุปของวันนี้
Schedule::call(fn () => app(AttendanceProcessor::class)->processRange(CarbonImmutable::today(), CarbonImmutable::today()))
    ->everyFifteenMinutes()->name('attendance:today')->withoutOverlapping();

// กลางคืน: ปิดยอดเมื่อวาน + เก็บตกย้อนหลัง 3 วัน (เครื่องสแกนออฟไลน์แล้ว push ตามมาทีหลัง)
Schedule::call(fn () => app(AttendanceProcessor::class)->processRange(CarbonImmutable::today()->subDays(3), CarbonImmutable::yesterday()))
    ->dailyAt('01:30')->name('attendance:nightly')->withoutOverlapping();

// PDPA: ลบรูป selfie ที่เก่ากว่ากำหนด (ข้อมูลเวลา/พิกัดยังอยู่ ลบเฉพาะรูป)
Schedule::call(function () {
    AttendancePunch::whereNotNull('selfie_path')
        ->where('punched_at', '<', now()->subDays(config('hr.gps.selfie_retention_days')))
        ->chunkById(200, function ($punches) {
            foreach ($punches as $punch) {
                Storage::disk('local')->delete($punch->selfie_path);
                $punch->forceFill(['selfie_path' => null])->saveQuietly();
            }
        });
})->dailyAt('02:30')->name('checkin:purge-selfies')->withoutOverlapping();

// PDPA: ลบข้อมูลใบหน้า (แม่แบบ + ภาพของโหมดทดลอง) ของคนที่พ้นสภาพ (ประกาศความเป็นส่วนตัว ข้อ 3: ภายใน 7 วันหลังพ้นสภาพ)
Schedule::call(fn () => EmployeeFace::whereHas('employee', fn ($q) => $q->where('status', 'resigned'))->get()->each->delete())
    ->dailyAt('02:35')->name('checkin:purge-faces')->withoutOverlapping();

// หน้าฝ่ายบริหาร "OT โฟร์แมนเทียบคนงาน": ยอด OT คนงานจาก ADMS (Artisan::call รันใน process เดียวกัน ไม่ใช้ proc_open)
Schedule::call(fn () => Artisan::call('hr:pull-adms-ot'))->dailyAt('05:30')->name('adms:worker-ot')->withoutOverlapping();

// พ้นวันผ่านทดลองงาน → สถานะเป็นประจำ (ผู้ใช้กำหนด 14 ธ.ค. 2569)
Schedule::call(fn () => Employee::confirmPassedProbation())->dailyAt('00:20')->name('employees:confirm-probation')->withoutOverlapping();

// ขั้นตอนพ้นสภาพ: ยกเลิกใบค้าง ย้ายลูกน้อง ตัด LINE ปิดบัญชีเว็บ ลบออกจากเครื่องสแกน (App\Services\Offboarding)
Schedule::call(fn () => app(Offboarding::class)->run())->dailyAt('00:30')->name('employees:offboard')->withoutOverlapping();

// กฎมาสาย (HR.008.01-2569): เสนอใบเตือนให้คนที่เวลาสายสะสมถึงเกณฑ์ — สถานะ "รอออก" ให้ HR ตรวจก่อนออกจริง
// ทำเฉพาะเมื่อ HR เปิด "ให้ระบบเสนอใบเตือนมาสายเอง" ในหน้ากฎบริษัท (ค่าเริ่มต้นปิด — กะรายคนต้องถูกก่อน)
Schedule::call(fn () => HrRules::value('late_auto_propose') ? app(LateService::class)->syncWarnings(CarbonImmutable::today()->year) : 0)
    ->dailyAt('02:00')->name('late:warnings')->withoutOverlapping();

// แจ้งเตือน LINE (ข้อกำหนด 8): ส่งคิวให้ n8n HR-NOTIFY · เตือนใบค้าง 4/24/48 ชม. (7.2) · สแกนที่ไม่ยืนยันใน 24 ชม. (4.6 S6)
Schedule::call(fn () => HrNotification::dispatchQueued())->everyMinute()->name('notify:dispatch')->withoutOverlapping();
Schedule::call(fn () => Announcement::notify())->everyMinute()->name('notify:news')->withoutOverlapping();
Schedule::call(fn () => PunchNotices::remind())->everyMinute()->name('notify:punch-reminders')->withoutOverlapping();
Schedule::call(fn () => ApprovalNotices::otReminder())->dailyAt('16:40')->name('notify:ot-1640')->withoutOverlapping();
// N13: ข้อกำหนดเขียน 08:30 — ปี 2026 ข้อมูลไซต์เข้า 09:25 จึงส่ง 10:00, ย้ายกลับ 08:30 เมื่อข้อมูลสด
Schedule::call(fn () => ApprovalNotices::unapprovedOvertime())->dailyAt('10:00')->name('notify:ot-unapproved')->withoutOverlapping();
Schedule::call(fn () => ApprovalNotices::remind())->hourly()->name('notify:approval-reminders')->withoutOverlapping();
Schedule::call(fn () => app(ScanRules::class)->expire())->hourly()->name('scan:expire-confirmations')->withoutOverlapping();

// ข้อมูลลดหย่อนภาษี (ข้อกำหนด 17.1, N54): เปิดรอบ 2 ม.ค. เตือนผู้ที่ยังไม่ยืนยัน 15 และ 25 ม.ค.
Schedule::call(function () {
    $year = (int) today()->year;
    Employee::whereNotNull('line_user_id')->where('status', '!=', 'resigned')
        ->whereNotIn('id', EmployeeForm::where(['form' => 'tax', 'year' => $year, 'section' => 'personal'])->whereIn('status', ['submitted', 'verified'])->select('employee_id'))
        ->each(fn (Employee $employee) => HrNotification::send($employee, 'N54', 'HR · แจ้งข้อมูลลดหย่อนภาษีปี '.($year + 543), 'ตรวจข้อมูลและกดยืนยันภายใน 31 ม.ค.', ['เปิดแบบฟอร์ม' => '/liff/tax'], key: "N54-{$year}-".today()->day."-{$employee->id}"));
})->cron('0 9 2,15,25 1 *')->name('notify:tax-round')->withoutOverlapping();
