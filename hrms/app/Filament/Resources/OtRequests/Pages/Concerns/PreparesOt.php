<?php

namespace App\Filament\Resources\OtRequests\Pages\Concerns;

use App\Models\Employee;
use App\Models\OtRequest;
use App\Models\PayPeriod;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;

trait PreparesOt
{
    protected function checkOt(array $data, ?int $ignoreRequestId = null): array
    {
        $user = auth()->user();

        // ไม่ใช่ HR/หัวหน้า = ของตัวเองเท่านั้น; หัวหน้าเลือกได้เฉพาะคนในขอบเขตข้อมูล
        if (! $user->canAny(['ot.manage', 'ot.approve'])) {
            $data['employee_id'] = $user->employee_id;
        }
        if (! Employee::visibleTo($user)->whereKey($data['employee_id'])->exists()) {
            Notification::make()->title('ไม่พบพนักงานในขอบเขตข้อมูลของคุณ')->danger()->send();
            $this->halt();
        }

        if (PayPeriod::isRangeLocked($data['work_date'], $data['work_date'])) {
            Notification::make()->title('วันที่อยู่ในงวดที่ปิด (ล็อก) แล้ว — ติดต่อ HR')->danger()->send();
            $this->halt();
        }

        $start = CarbonImmutable::parse($data['start_time']);
        $end = CarbonImmutable::parse($data['end_time']);
        $data['requested_minutes'] = (int) $start->diffInMinutes($end);

        $overlaps = OtRequest::where('employee_id', $data['employee_id'])
            ->whereDate('work_date', $data['work_date'])
            ->whereIn('status', ['pending', 'approved'])
            ->where('start_time', '<', $end->format('H:i:s'))->where('end_time', '>', $start->format('H:i:s'))
            ->when($ignoreRequestId, fn ($q) => $q->whereKeyNot($ignoreRequestId))
            ->exists();
        if ($overlaps) {
            Notification::make()->title('มีคำขอ OT ช่วงเวลาซ้อนกันอยู่แล้ว')->danger()->send();
            $this->halt();
        }

        return $data;
    }
}
