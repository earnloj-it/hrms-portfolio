<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\HrNotification;
use App\Models\OtRequest;
use App\Models\ScanCheck;
use App\Models\Shift;
use App\Support\HrRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * กฎกรองและยืนยันสแกน S2–S6 (ข้อกำหนด 4.6) — S1 (สแกนซ้ำ) อยู่ใน AttendanceProcessor::distinctPunches, S4 = สแกนท้ายสุดเป็นเวลาออกอยู่แล้ว
 *   S2 สแกนใบหน้าที่ห่างทุกจุดสแกนเกิน ±SCAN_TOLERANCE → ถามพนักงาน ระหว่างรอ/ไม่ตอบ/ตอบไม่ใช่ = ไม่ใช้คำนวณ
 *   S3 สแกนช่วงพักครั้งเดียว หรือ 2 ครั้งห่างกันไม่ถึง LUNCH_MIN → ถามว่าอยู่ในสถานที่ทำงาน (ไม่มีผลกับการคำนวณ เพราะยังไม่บังคับสแกนพัก)
 *   S5 มี OT ที่อนุมัติและสแกนออกหลังเลิกกะ → ให้ยืนยันชั่วโมง OT (ชั่วโมงที่จ่ายยังเป็น min(เวลาที่อนุมัติ, สแกนออก) ตาม 4.5)
 *   S6 ไม่ตอบใน CONFIRM_SLA → expire(): S3 ส่งหัวหน้างานยืนยันแทน · S5 แจ้งหัวหน้างานว่าใช้ชั่วโมงที่คำนวณ
 * ถามเฉพาะวันที่เปิด scan_confirm (กฎบริษัท มีผล 2570) และเป็นวันนี้/เมื่อวาน — คำนวณย้อนหลังไม่ส่งข้อความเก่า
 */
class ScanRules
{
    /**
     * @param  Collection<int, array{at: CarbonImmutable, face: bool}>  $punches  สแกนที่ผ่าน S1 แล้ว
     * @return Collection<int, CarbonImmutable> สแกนที่ใช้คำนวณ
     */
    public function filter(Employee $employee, CarbonImmutable $date, Shift $shift, Collection $punches): Collection
    {
        if (! HrRules::value('scan_confirm', $date)) {
            return $punches->pluck('at');
        }
        if ($date->gte(CarbonImmutable::today()->subDay())) {
            $this->walkPast($employee, $date, $shift, $punches);
            $this->lunch($employee, $date, $shift, $punches->pluck('at'));
        }
        $excluded = ScanCheck::where('employee_id', $employee->id)->whereDate('work_date', $date)->where('rule', 'S2')->where('status', '!=', 'yes')
            ->pluck('punched_at')->map(fn ($at) => $at->format('Y-m-d H:i:s'))->all();

        return $punches->pluck('at')->reject(fn (CarbonImmutable $at) => in_array($at->format('Y-m-d H:i:s'), $excluded, true))->values();
    }

    /** S5 — เรียกหลังคำนวณ OT ของวันนั้นแล้ว */
    public function overtime(Employee $employee, CarbonImmutable $date, Shift $shift, ?CarbonImmutable $lastOut, int $otMinutes): void
    {
        if (! $lastOut || $otMinutes <= 0 || ! HrRules::value('scan_confirm', $date) || $date->lt(CarbonImmutable::today()->subDay())
            || $lastOut->lte($date->setTimeFromTimeString($shift->end_time))) {
            return;
        }
        $check = $this->find($employee, $date, 'S5') ?? new ScanCheck(['employee_id' => $employee->id, 'work_date' => $date->toDateString(), 'rule' => 'S5']);
        if ($check->exists && $check->status !== 'pending') {
            return;
        }
        $detail = 'ทำ OT '.intdiv($otMinutes, 60).' ชม.'.($otMinutes % 60 ? ' '.($otMinutes % 60).' นาที' : '').' เลิกเวลา '.$lastOut->format('H:i').' ตามเวลาสแกนออก';
        $isNew = ! $check->exists;
        $check->fill(['punched_at' => $lastOut, 'detail' => $detail])->save();
        if ($isNew) {
            $this->ask($check, 'N45', 'HR · ยืนยันชั่วโมง OT', $detail, 'ถูกต้อง', 'ไม่ถูกต้อง');
        }
    }

    /** S6 — ทุกชั่วโมง */
    public function expire(): int
    {
        $checks = ScanCheck::where('status', 'pending')->where('created_at', '<', now()->subHours((int) HrRules::value('confirm_sla_hours')))->with('employee.manager')->get();
        foreach ($checks as $check) {
            $check->update(['status' => 'expired']);
            $who = $check->employee->full_name.' · '.$check->work_date->format('d/m/Y');
            match ($check->rule) {
                'S3' => HrNotification::send($check->employee->manager, 'N44', 'HR · ยืนยันแทนลูกทีม: อยู่ในสถานที่ทำงานช่วงพักกลางวัน', $who.' ไม่ได้ตอบภายใน 24 ชม.', [
                    'ใช่' => "/liff/scan/{$check->id}/yes", 'ไม่ใช่' => "/liff/scan/{$check->id}/no",
                ]),
                'S5' => HrNotification::send($check->employee->manager, 'N45', 'HR · OT ไม่ได้รับการยืนยันจากพนักงาน', "{$who} — {$check->detail} ระบบใช้ชั่วโมงตามที่คำนวณ", ['ดูทีม' => '/liff/approve']),
                default => null,
            };
        }

        return $checks->count();
    }

    private function walkPast(Employee $employee, CarbonImmutable $date, Shift $shift, Collection $punches): void
    {
        $tolerance = (int) HrRules::value('scan_tolerance_minutes', $date);
        $points = collect($shift->scanPoints())->values()
            ->merge(OtRequest::where('employee_id', $employee->id)->where('status', 'approved')->whereDate('work_date', $date)->get()->flatMap(fn (OtRequest $ot) => [$ot->start_time, $ot->end_time]))
            ->map(fn (string $time) => $date->setTimeFromTimeString($time));

        // ข้อ 4.7: สแกนก่อน 08:00 ของพนักงานขับรถ (เข้างานเช้า + ส่งคนงานที่ไซต์) ไม่เข้ากฎ S2
        $driverMorning = $employee->isDriver() ? $date->setTime(8, 0) : null;
        foreach ($punches->where('face', true) as $punch) {
            if (($driverMorning && $punch['at']->lt($driverMorning)) || $points->contains(fn (CarbonImmutable $point) => abs($point->diffInMinutes($punch['at'])) <= $tolerance)) {
                continue;
            }
            if (! $this->find($employee, $date, 'S2', $punch['at'])) {
                $check = ScanCheck::create(['employee_id' => $employee->id, 'work_date' => $date->toDateString(), 'rule' => 'S2', 'punched_at' => $punch['at']]);
                $this->ask($check, 'N43', 'HR · สแกนผิดปกติรอยืนยัน', 'เวลา '.$punch['at']->format('H:i').' ที่เครื่องสแกนใบหน้า เป็นการสแกนของคุณหรือไม่', 'ใช่', 'ไม่ใช่');
            }
        }
    }

    /** @param Collection<int, CarbonImmutable> $times */
    private function lunch(Employee $employee, CarbonImmutable $date, Shift $shift, Collection $times): void
    {
        if (! $shift->break_start || ! $shift->break_end || $times->count() < 2) {
            return;
        }
        $tolerance = (int) HrRules::value('scan_tolerance_minutes', $date);
        $from = $date->setTimeFromTimeString($shift->break_start)->subMinutes($tolerance);
        $until = $date->setTimeFromTimeString($shift->break_end)->addMinutes($tolerance);
        if ($until->isFuture()) {
            return; // ช่วงพักยังไม่จบ — สแกนกลับเข้าอาจยังมาไม่ถึง
        }
        // ไม่นับสแกนแรกของวัน (มาทำงานช่วงสาย) เป็นสแกนพัก
        $lunch = $times->slice(1)->filter(fn (CarbonImmutable $at) => $at->between($from, $until))->values();
        if ($lunch->isEmpty() || ($lunch->count() >= 2 && $lunch->first()->diffInMinutes($lunch->last()) >= (int) HrRules::value('lunch_min_minutes', $date))) {
            return;
        }
        if (! $this->find($employee, $date, 'S3')) {
            $check = ScanCheck::create(['employee_id' => $employee->id, 'work_date' => $date->toDateString(), 'rule' => 'S3', 'punched_at' => $lunch->first()]);
            $this->ask($check, 'N44', 'HR · ยืนยันช่วงพักกลางวัน', 'วันนี้คุณอยู่ในสถานที่ทำงานช่วงพักกลางวันใช่หรือไม่', 'ใช่', 'ไม่ใช่');
        }
    }

    // whereDate: sqlite (เทสต์) เก็บ date เป็น "Y-m-d 00:00:00" — firstOrCreate เทียบ string ตรง ๆ จะสร้างซ้ำ
    private function find(Employee $employee, CarbonImmutable $date, string $rule, ?CarbonImmutable $at = null): ?ScanCheck
    {
        return ScanCheck::where('employee_id', $employee->id)->whereDate('work_date', $date)->where('rule', $rule)
            ->when($at, fn ($q) => $q->where('punched_at', $at->format('Y-m-d H:i:s')))->first();
    }

    private function ask(ScanCheck $check, string $code, string $title, string $body, string $yes, string $no): void
    {
        HrNotification::send($check->employee, $code, $title, $body, [$yes => "/liff/scan/{$check->id}/yes", $no => "/liff/scan/{$check->id}/no"], 'urgent');
    }
}
