<?php

namespace App\Filament\Pages\Executive;

use App\Models\Department;
use App\Models\Employee;
use App\Services\ExecutiveStats;
use App\Services\LateService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/** ฝ่ายบริหาร · ภาพรวม — ตัวชี้วัดเทียบเกณฑ์ + แนวโน้ม 12 เดือน */
class Overview extends ExecutivePage
{
    public const PERIODS = ['today' => 'วันล่าสุด', 'month' => 'เดือนนี้', '3m' => '3 เดือน', '12m' => '12 เดือน'];

    protected static ?string $navigationLabel = 'ภาพรวม';

    protected static ?string $title = 'ฝ่ายบริหาร · ภาพรวม';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.executive.overview';

    #[Url]
    public string $period = 'month';

    #[Url]
    public string $department = '';

    #[Url]
    public string $type = '';

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function range(): array
    {
        $today = CarbonImmutable::today();

        return match ($this->period) {
            'today' => array_fill(0, 2, CarbonImmutable::parse($this->stats()->days($today->subDays(13), $today)->max('work_date') ?? $today)),
            '3m' => [$today->subMonths(3)->addDay(), $today],
            '12m' => [$today->subYear()->addDay(), $today],
            default => [$today->startOfMonth(), $today],
        };
    }

    public function departments(): Collection
    {
        return Department::where('requires_scan', true)->orderBy('name')->pluck('name', 'id');
    }

    /** @return array<int, array{label: string, value: string, note: string, grade: string}> grade: ok | warn | bad | none | off */
    public function kpis(): array
    {
        $stats = $this->stats();
        $dept = (int) $this->department ?: null;
        $type = $this->type ?: null;
        [$from, $to] = $this->range();
        $rows = $stats->days($from, $to, $dept, $type);
        $s = $stats->summarize($rows);

        $late = app(LateService::class);
        $overGrace = $rows->where('status', 'late')->groupBy(fn (object $r) => $r->employee_id.substr($r->work_date, 0, 7))
            ->filter(fn (Collection $m) => $late->excess((int) $m->sum('late_minutes')) > 0)->map->first()->unique('employee_id')->count();
        $staff = $stats->people()->where('status', '!=', 'resigned')
            ->when($dept, fn (Collection $c) => $c->where('department_id', $dept))->when($type, fn (Collection $c) => $c->where('employment_type', $type))->count();
        $overRate = ExecutiveStats::pct($overGrace, $staff);
        $overOt = $stats->workload()['rows']->where('state', 'over')
            ->when($dept, fn (Collection $c) => $c->filter(fn (array $r) => $r['employee']->department_id === $dept))->count();
        $head = $stats->headcount($to, $dept);
        $moved = $head - $stats->headcount($to->startOfMonth()->subDay(), $dept);
        $turnover = $stats->turnover($to, $dept);
        $pct = fn (?float $v) => $v === null ? '–' : number_format($v, 1).'%';

        return [
            ['label' => 'พนักงานทั้งหมด', 'value' => $head.' คน', 'note' => ($moved >= 0 ? '+' : '').$moved.' จากสิ้นเดือนก่อน', 'grade' => 'ok'],
            ['label' => 'อัตราการมาทำงาน', 'value' => $pct($s['attendance']), 'note' => 'เป้า '.ExecutiveStats::LIMITS['attendance'].'% ขึ้นไป', 'grade' => ExecutiveStats::grade('attendance', $s['attendance'])],
            ['label' => 'ขาดงานไม่วางแผน', 'value' => $pct($s['unplanned_rate']), 'note' => 'ขาดงาน ลาป่วย ลากิจฉุกเฉิน · เกณฑ์เหลือง 3% แดง 5%', 'grade' => ExecutiveStats::grade('unplanned', $s['unplanned_rate'])],
            ['label' => 'สายเกินอนุโลม', 'value' => $pct($overRate), 'note' => $overGrace.' คน · เกณฑ์เหลือง 10%', 'grade' => ExecutiveStats::grade('late_over', $overRate)],
            ['label' => 'ชั่วโมง OT', 'value' => number_format($s['ot_hours']).' ชม.', 'note' => $s['ot_share'] === null ? 'ยังไม่มีข้อมูล' : 'OT '.$s['ot_share'].'% ของชั่วโมงทำงาน', 'grade' => 'ok'],
            ['label' => 'OT เกิน '.ExecutiveStats::OT_WEEK_CAP.' ชม./สัปดาห์', 'value' => $overOt.' คน', 'note' => '7 วันล่าสุด · เพดานตามกฎกระทรวง', 'grade' => $overOt ? 'bad' : 'ok'],
            ['label' => 'อัตราลาออก 12 เดือน', 'value' => $pct($turnover), 'note' => 'เกณฑ์เหลือง 15%', 'grade' => ExecutiveStats::grade('turnover', $turnover)],
            ['label' => 'กำลังคนจริงเทียบแผน', 'value' => '–', 'note' => 'ยังไม่มีแผนกำลังคนในระบบ', 'grade' => 'off'],
        ];
    }

    /** @return array<string, array{label: string, unplanned: ?float, late: ?float, ot: float, turnover: ?float}> 12 เดือนล่าสุด */
    public function months(): array
    {
        $dept = (int) $this->department ?: null;

        return collect($this->stats()->byMonth($dept, $this->type ?: null))->map(function (array $s, string $ym) use ($dept) {
            $end = CarbonImmutable::parse($ym.'-01')->endOfMonth();

            return [
                'label' => self::MONTHS[(int) substr($ym, 5)],
                'unplanned' => $s['unplanned_rate'], 'late' => $s['late_rate'], 'ot' => $s['ot_hours'],
                'turnover' => $this->stats()->turnover($end->gt(today()) ? today() : $end, $dept),
            ];
        })->all();
    }

    public function types(): array
    {
        return Employee::TYPES;
    }
}
