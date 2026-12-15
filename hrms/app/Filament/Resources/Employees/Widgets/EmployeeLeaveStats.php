<?php

namespace App\Filament\Resources\Employees\Widgets;

use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\SiteOffQuota;
use App\Services\LeaveService;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;

/** สถิติการลาของพนักงานหนึ่งคนในปีที่เลือก: สิทธิ์ / ใช้แล้ว / รออนุมัติ / คงเหลือ ต่อประเภท + สายสะสม + ใบเตือน */
class EmployeeLeaveStats extends Widget
{
    protected int|string|array $columnSpan = 'full';

    // แสดงพร้อมหน้า ไม่โหลดตามหลัง — เป็นข้อมูลหลักของหน้าดูพนักงาน
    protected static bool $isLazy = false;

    protected string $view = 'filament.widgets.employee-leave-stats';

    public ?Employee $record = null;

    public int $year = 0;

    public static function canView(): bool
    {
        return auth()->user()?->can('leave.view') ?? false;
    }

    public function mount(): void
    {
        $this->year = $this->year ?: now()->year;
    }

    /** @return Collection<int, array{name: string, paid: bool, entitlement: ?float, used: float, pending: float, remaining: ?float}> */
    public function leaveRows(): Collection
    {
        $service = app(LeaveService::class);

        return LeaveType::where('is_active', true)->orderBy('code')->get()
            ->map(fn (LeaveType $type) => ['name' => $type->name, 'paid' => $type->is_paid, 'shared' => $type->shares_quota_with_id !== null]
                + $service->balance($this->record, $type, $this->year))
            // ไม่มีสิทธิ์ (หรือไม่จำกัดวัน) และไม่เคยใช้ = ไม่ต้องแสดง
            ->reject(fn (array $row) => ! $row['entitlement'] && $row['used'] == 0 && $row['pending'] == 0)
            ->values();
    }

    /** @return Collection<int, int> เดือน → โควตาวันหยุดไซต์งาน ของปีที่เลือก */
    public function siteQuota(): Collection
    {
        return SiteOffQuota::where('employee_id', $this->record->id)->whereYear('month', $this->year)->orderBy('month')->get()
            ->mapWithKeys(fn (SiteOffQuota $q) => [$q->month->month => $q->days]);
    }
}
