<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Device;
use App\Models\DeviceCommand;
use App\Models\Employee;
use App\Support\LiffRequests;

/**
 * ขั้นตอนพ้นสภาพ — รันทุกคืน กับคนที่พ้นสภาพแล้ว (สถานะ "พ้นสภาพ" หรือเลยวันพ้นสภาพ) ที่ยังไม่เคยทำ
 *   1. ยกเลิกคำขอที่ยังค้าง (ใบลา / ใบบันทึกเวลา / OT)
 *   2. ลูกน้อง → หัวหน้าชั้นถัดไปที่ยังทำงาน · ใบที่เคยให้คนนี้อนุมัติลำดับ 2 (กรรมการ) → ฝ่ายบุคคลแทน
 *   3. ตัดการผูก LINE · ปิดบัญชีเว็บ
 *   4. สั่งเครื่องสแกนทุกเครื่องลบผู้ใช้ (ลายนิ้วมือ/ใบหน้าลบไปด้วย — PDPA)
 * ทำหลังวันพ้นสภาพผ่านไปแล้ว ไม่ทำทันทีที่เปลี่ยนสถานะ — ถ้า HR ตั้งผิดยังแก้ทันก่อนลายนิ้วมือถูกลบ
 */
class Offboarding
{
    /** @return list<string> สรุปสิ่งที่ทำ ทีละคน */
    public function run(): array
    {
        $done = [];
        Employee::whereNull('offboarded_at')
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('status', 'resigned')->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '<', today())))
                ->orWhereDate('end_date', '<', today()))
            ->each(function (Employee $leaver) use (&$done) {
                $done[] = "{$leaver->employee_code} ".$this->offboard($leaver);
            });

        return $done;
    }

    public function offboard(Employee $leaver): string
    {
        $cancelled = 0;
        foreach (LiffRequests::KINDS as $kind) {
            $cancelled += $kind['model']::where('employee_id', $leaver->id)->whereIn('status', ['pending', 'consent'])
                ->update(['status' => 'cancelled', 'decided_at' => now(), 'decision_note' => 'พ้นสภาพ']);
        }

        $boss = $leaver->activeManager();
        Department::where('head_employee_id', $leaver->id)->get()->each->update(['head_employee_id' => $boss?->id]);
        Department::where('director_employee_id', $leaver->id)->get()->each->update(['director_employee_id' => null]);
        $team = Employee::where('manager_id', $leaver->id)->update(['manager_id' => $boss?->id]);
        $directed = Employee::where('director_id', $leaver->id)->update(['director_id' => null]);

        $leaver->forceFill(['line_user_id' => null, 'line_link_code' => null, 'line_link_code_expires_at' => null, 'offboarded_at' => now()])->save();
        $leaver->user?->update(['is_active' => false]);

        $devices = 0;
        if ($leaver->scan_pin) {
            foreach (Device::where('is_active', true)->pluck('sn') as $sn) {
                DeviceCommand::create(['sn' => $sn, 'command' => "DATA DELETE USERINFO PIN={$leaver->scan_pin}"]);
                $devices++;
            }
        }

        $summary = "ยกเลิกคำขอค้าง {$cancelled} · ลูกน้อง {$team} คนย้ายไปหัวหน้า ".($boss?->full_name ?? '(ว่าง — HR ต้องกำหนด)')
            ." · กรรมการของ {$directed} คนว่าง (ลำดับ 2 ไปฝ่ายบุคคล) · ตัด LINE · ปิดบัญชีเว็บ · สั่งลบจากเครื่องสแกน {$devices} เครื่อง";
        activity()->performedOn($leaver)->log("ขั้นตอนพ้นสภาพ: {$summary}");

        return $summary;
    }
}
