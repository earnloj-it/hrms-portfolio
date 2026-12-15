<?php

namespace App\Filament\Resources\LeaveRequests\Pages\Concerns;

use App\Models\Employee;
use App\Models\LeaveType;
use App\Services\LeaveService;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;

trait ValidatesLeave
{
    /** ตรวจกติกาการลา + เติม days — ไม่ผ่านให้แจ้งเตือนแล้วหยุดการบันทึก */
    protected function checkLeave(array $data, ?int $ignoreRequestId = null): array
    {
        $user = auth()->user();

        // กันการแก้ employee_id ฝั่ง client: ไม่ใช่ HR = ของตัวเองเท่านั้น และต้องอยู่ในขอบเขตข้อมูล
        if (! $user->can('leave.manage')) {
            $data['employee_id'] = $user->employee_id;
        }
        $employee = Employee::visibleTo($user)->find($data['employee_id']);
        $type = LeaveType::where('is_active', true)->find($data['leave_type_id']);
        if (! $employee || ! $type) {
            Notification::make()->title('ไม่พบพนักงานหรือประเภทการลา')->danger()->send();
            $this->halt();
        }

        $service = app(LeaveService::class);
        $start = CarbonImmutable::parse($data['start_date']);
        $end = CarbonImmutable::parse($data['end_date']);

        $errors = $service->validate($employee, $type, $start, $end, $data['day_part'], $user->can('leave.manage'), $ignoreRequestId);
        if ($errors) {
            Notification::make()->title('ยื่นใบลาไม่ได้')->body(implode("\n", $errors))->danger()->persistent()->send();
            $this->halt();
        }

        $data['days'] = $service->countDays($employee, $start, $end, $data['day_part'], $type);
        if (! $user->can('leave.manage')) {
            unset($data['exclude_from_bonus']); // เฉพาะ HR ตัดสินว่าใบลานี้ไม่นับในเกณฑ์โบนัส
        }

        return $data;
    }
}
