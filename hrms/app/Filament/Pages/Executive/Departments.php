<?php

namespace App\Filament\Pages\Executive;

use App\Services\ExecutiveStats;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** ฝ่ายบริหาร · เทียบหน่วยงาน — เดือนนี้ถึงวันนี้ + ความเร็วการอนุมัติ */
class Departments extends ExecutivePage
{
    protected static ?string $navigationLabel = 'เทียบหน่วยงาน';

    protected static ?string $title = 'ฝ่ายบริหาร · เทียบหน่วยงาน';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.executive.departments';

    /** @return Collection<int, array> แถวต่อหน่วยงาน (เฉพาะหน่วยงานที่ต้องสแกน) + แถวสุดท้าย "ทั้งบริษัท" */
    public function rows(): Collection
    {
        $stats = $this->stats();
        $today = CarbonImmutable::today();
        $last = [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()];
        $over = $stats->workload()['rows']->where('state', 'over');
        $row = function (string $name, ?int $id) use ($stats, $today, $last, $over) {
            $s = $stats->summarize($stats->days($today->startOfMonth(), $today, $id));
            $turnover = $stats->turnover($today, $id);
            $people = $stats->people()->where('status', '!=', 'resigned')->when($id, fn (Collection $c) => $c->where('department_id', $id))->count();

            return $s + [
                'name' => $name, 'people' => $people,
                'over' => $over->when($id, fn (Collection $c) => $c->filter(fn (array $r) => $r['employee']->department_id === $id))->count(),
                'turnover' => $turnover,
                'ot_per_person' => $people ? round($stats->summarize($stats->days($last[0], $last[1], $id))['ot_hours'] / $people, 1) : 0.0,
                'grades' => [
                    'attendance' => ExecutiveStats::grade('attendance', $s['attendance']),
                    'unplanned' => ExecutiveStats::grade('unplanned', $s['unplanned_rate']),
                    'turnover' => ExecutiveStats::grade('turnover', $turnover),
                ],
            ];
        };

        return $stats->people()->where('status', '!=', 'resigned')->whereNotNull('department_id')->groupBy('department_id')
            ->map(fn (Collection $people, int $id) => $row($people->first()->department->name, $id))
            ->sortByDesc('people')->values()->push($row('ทั้งบริษัท', null) + ['total' => true]);
    }

    public function approvals(): Collection
    {
        return $this->stats()->approvalSpeed();
    }
}
