<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\CheckIn;
use App\Filament\Resources\LeaveRequests\LeaveRequestResource;
use App\Filament\Resources\OtRequests\OtRequestResource;
use App\Filament\Resources\TimeAdjustments\TimeAdjustmentResource;
use App\Models\AttendanceDay;
use App\Models\LeaveType;
use App\Services\AttendanceProcessor;
use App\Services\LeaveService;
use App\Support\TimeBar;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;

/** "วันนี้ของฉัน" — แท่งเวลา 7 วันล่าสุดของตัวเอง + วันลาคงเหลือ + ทางลัด (สำหรับทุกบัญชีที่ผูกพนักงาน) */
class MyDay extends Widget
{
    protected static ?int $sort = 2; // ต่อจากรายงานเช้า; พนักงานทั่วไปเห็นเฉพาะ widget นี้

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.my-day';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->employee_id;
    }

    /** @return Collection<int, array{date: CarbonImmutable, bar: array, total: string}> วันนี้อยู่บนสุด */
    public function week(): Collection
    {
        $employee = auth()->user()->employee;
        $shift = app(AttendanceProcessor::class)->shiftFor($employee);
        $today = CarbonImmutable::today();

        $days = AttendanceDay::with('leaveType')->where('employee_id', $employee->id)
            // whereDate: sqlite เก็บ date เป็น "Y-m-d 00:00:00" — whereBetween ด้วย string จะตัดวันสุดท้ายทิ้ง
            ->whereDate('work_date', '>=', $today->subDays(6))->whereDate('work_date', '<=', $today)
            ->get()->keyBy(fn (AttendanceDay $day) => $day->work_date->toDateString());

        return collect(range(0, 6))->map(function (int $back) use ($today, $days, $shift) {
            $date = $today->subDays($back);
            $day = $days->get($date->toDateString());

            return [
                'date' => $date,
                'bar' => TimeBar::for($day, $shift, $back === 0 ? CarbonImmutable::now() : null),
                'total' => match (true) {
                    ! $day => '—',
                    in_array($day->status, ['off', 'holiday'], true) => 'หยุด',
                    $day->status === 'leave' => 'ลา',
                    $day->status === 'absent' => 'ขาด',
                    $day->status === 'incomplete' => 'ไม่ครบ',
                    $day->worked_minutes > 0 => TimeBar::hhmm($day->worked_minutes + $day->ot_minutes),
                    $day->first_in !== null => 'เข้า '.$day->first_in->format('H:i'),
                    default => '—',
                },
            ];
        });
    }

    /** @return Collection<int, array{name: string, remaining: float}> เฉพาะประเภทที่มีโควตาจริง */
    public function leaveBalances(): Collection
    {
        $employee = auth()->user()->employee;
        $service = app(LeaveService::class);

        return LeaveType::where('is_active', true)->whereNull('shares_quota_with_id')->orderBy('code')->get()
            ->map(fn (LeaveType $type) => ['name' => $type->name] + $service->balance($employee, $type, now()->year))
            ->filter(fn (array $row) => $row['entitlement'] !== null && $row['entitlement'] > 0)
            ->values();
    }

    /** @return array<int, array{label: string, url: string, primary: bool}> */
    public function shortcuts(): array
    {
        $user = auth()->user();

        return array_values(array_filter([
            $user->can('checkin.use') ? ['label' => 'ลงเวลา', 'url' => CheckIn::getUrl(), 'primary' => true] : null,
            $user->can('leave.create') ? ['label' => 'ยื่นใบลา', 'url' => LeaveRequestResource::getUrl('create'), 'primary' => false] : null,
            $user->can('ot.create') ? ['label' => 'ขอ OT', 'url' => OtRequestResource::getUrl('create'), 'primary' => false] : null,
            $user->can('adjust.create') ? ['label' => 'ขอปรับเวลา', 'url' => TimeAdjustmentResource::getUrl('create'), 'primary' => false] : null,
        ]));
    }
}
