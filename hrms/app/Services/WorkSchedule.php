<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Shift;
use App\Models\WorkScheduleDay;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * วันนี้พนักงานคนนี้ต้องทำงานไหม: ตารางรายคนรายวัน (work_schedule_days) ก่อน ไม่มีจึงใช้วันทำงานของกะ + วันหยุดบริษัท
 * singleton — preload() ก่อนวนหลายคนหลายวันเพื่อไม่ให้ยิง query รายแถว
 */
class WorkSchedule
{
    /** @var array<int, array<string, string>> */
    private array $days = [];

    /** @var array<int, array{0: string, 1: string}> ช่วงที่โหลดแล้วของแต่ละคน */
    private array $loaded = [];

    /** @param iterable<int, int> $employeeIds */
    public function preload(iterable $employeeIds, CarbonInterface $from, CarbonInterface $to): void
    {
        $ids = collect($employeeIds)->values();
        $range = [$from->toDateString(), $to->toDateString()];
        foreach ($ids as $id) {
            $this->days[$id] = [];
            $this->loaded[$id] = $range;
        }
        WorkScheduleDay::query()->toBase()->whereIn('employee_id', $ids)
            ->whereDate('date', '>=', $range[0])->whereDate('date', '<=', $range[1])
            ->get(['employee_id', 'date', 'kind'])
            ->each(function (object $row) {
                $this->days[$row->employee_id][substr((string) $row->date, 0, 10)] = $row->kind;
            });
    }

    public function forget(): void
    {
        $this->days = $this->loaded = [];
    }

    /** work | off | holiday ตามตารางรายคน, null = ไม่ได้ระบุ */
    public function explicit(int $employeeId, CarbonInterface $date): ?string
    {
        $key = $date->toDateString();
        [$from, $to] = $this->loaded[$employeeId] ?? ['9999', '0000'];
        if ($key < $from || $key > $to) {
            return WorkScheduleDay::where('employee_id', $employeeId)->whereDate('date', $key)->value('kind');
        }

        return $this->days[$employeeId][$key] ?? null;
    }

    public function kind(Employee $employee, CarbonInterface $date, ?Shift $shift, bool $isHoliday): string
    {
        return $this->explicit($employee->id, $date) ?? match (true) {
            $isHoliday => 'holiday',
            $shift !== null => $shift->worksOn(CarbonImmutable::parse($date)->dayOfWeekIso) ? 'work' : 'off',
            default => $date->dayOfWeekIso === 7 ? 'off' : 'work',
        };
    }
}
