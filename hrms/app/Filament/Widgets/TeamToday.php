<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\AttendanceTimeline;
use App\Filament\Pages\PendingWork;
use App\Filament\Resources\Devices\DeviceResource;
use App\Filament\Resources\EmployeeDevices\EmployeeDeviceResource;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Models\Device;
use App\Models\EmployeeDevice;
use App\Models\LeaveRequest;
use App\Models\OtRequest;
use App\Models\TimeAdjustment;
use App\Services\DailyBoard;
use Filament\Widgets\Widget;

/**
 * "รายงานเช้า" — เรียงเหมือนรายงานสแกนนิ้วใน LINE 09:15: ยอดรวม → ใครสาย / ใครยังไม่สแกน / ใครลา → รายหน่วยงาน
 * + รายการที่ต้องทำต่อ — ทุกตัวเลขอยู่ในขอบเขตข้อมูลของผู้ใช้ (ข้อมูลจาก DailyBoard)
 */
class TeamToday extends Widget
{
    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.team-today';

    public static function canView(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->can('attendance.view') && $user->dataScope() !== 'self');
    }

    /** @return array ดู DailyBoard::for() */
    public function board(): array
    {
        return app(DailyBoard::class)->for(auth()->user());
    }

    /** ลิงก์หน้าพนักงาน (สถิติการลา/ใบเตือน) — null ถ้าผู้ดูไม่มีสิทธิ์หรือจับคู่รหัสไม่ได้ */
    public function employeeUrl(?int $id): ?string
    {
        return $id && auth()->user()->can('employee.view') ? EmployeeResource::getUrl('view', ['record' => $id]) : null;
    }

    /** @return array<int, array{label: string, count: int, url: string}> เฉพาะรายการที่มีงานค้าง */
    public function todo(): array
    {
        $user = auth()->user();
        $items = [
            ['label' => 'ใบลารออนุมัติ', 'count' => LeaveRequest::awaiting($user)->count(), 'url' => PendingWork::getUrl(['kind' => 'leave'])],
            ['label' => 'คำขอ OT รออนุมัติ', 'count' => OtRequest::awaiting($user)->count(), 'url' => PendingWork::getUrl(['kind' => 'ot'])],
            ['label' => 'คำขอปรับเวลารออนุมัติ', 'count' => TimeAdjustment::awaiting($user)->count(), 'url' => PendingWork::getUrl(['kind' => 'adjust'])],
        ];
        if ($user->can('checkin.manage')) {
            $items[] = ['label' => 'มือถือพนักงานรออนุมัติ', 'count' => EmployeeDevice::where('status', 'pending')->count(), 'url' => EmployeeDeviceResource::getUrl()];
        }
        if ($user->can('device.view')) {
            $offline = Device::where('is_active', true)->get()->reject->isOnline()->count();
            $items[] = ['label' => 'เครื่องสแกนออฟไลน์', 'count' => $offline, 'url' => DeviceResource::getUrl()];
        }

        return array_values(array_filter($items, fn (array $item) => $item['count'] > 0));
    }

    public function timelineUrl(): string
    {
        return AttendanceTimeline::getUrl();
    }
}
