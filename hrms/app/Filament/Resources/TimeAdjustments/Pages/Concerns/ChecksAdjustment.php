<?php

namespace App\Filament\Resources\TimeAdjustments\Pages\Concerns;

use App\Models\Employee;
use App\Models\PayPeriod;
use Filament\Notifications\Notification;

trait ChecksAdjustment
{
    protected function checkAdjustment(array $data): array
    {
        $user = auth()->user();

        if (! $user->canAny(['adjust.manage', 'adjust.approve'])) {
            $data['employee_id'] = $user->employee_id;
        }
        $employee = Employee::visibleTo($user)->find($data['employee_id']);

        $error = match (true) {
            ! $employee => 'ไม่พบพนักงานในขอบเขตข้อมูลของคุณ',
            ! $employee->scan_pin => 'พนักงานยังไม่มีรหัสบนเครื่องสแกน (PIN) — ให้ HR ตั้งค่าก่อน',
            PayPeriod::isRangeLocked($data['work_date'], $data['work_date']) => 'วันที่อยู่ในงวดที่ปิด (ล็อก) แล้ว — ติดต่อ HR',
            default => null,
        };
        if ($error) {
            Notification::make()->title($error)->danger()->send();
            $this->halt();
        }

        return $data;
    }
}
