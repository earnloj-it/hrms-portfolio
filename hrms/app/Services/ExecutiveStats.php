<?php

namespace App\Services;

use App\Models\AttendanceDay;
use App\Models\Department;
use App\Models\DepartmentMove;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OtRequest;
use App\Models\Site;
use App\Models\TimeAdjustment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ตัวเลขหน้าฝ่ายบริหาร (แบบหน้าจอ ธ.ค. 2569 หน้า 15–17) — คิดจากผลประมวลเวลารายวัน (attendance_days) ทั้งบริษัท ไม่มีตัวเลขเงิน
 * นับเฉพาะคนที่ต้องสแกนนิ้ว (ฝ่ายบริหาร/คนที่ยกเว้นสแกน ไม่มีสาย/ขาด จึงไม่นำมาคิดอัตรา)
 * shortcut: อ่านแถวรายวันย้อนหลัง 12 เดือนมารวมใน PHP (~100 คน × 365 วัน) — ถ้าพนักงานเกินหลักพัน ให้ย้ายไปรวมใน SQL หรือทำตารางสรุปรายเดือน
 */
class ExecutiveStats
{
    /** เกณฑ์ตามแบบ: [เหลือง, แดง] (%) — attendance คือเป้า "ไม่ต่ำกว่า" */
    public const LIMITS = ['attendance' => 97, 'unplanned' => [3, 5], 'late_over' => 10, 'turnover' => 15];

    public const OT_WEEK_CAP = 36;

    /** ลาที่ไม่ได้วางแผน: ลาป่วย (03/07/11) + ลากิจฉุกเฉิน (10/12) */
    public const UNPLANNED_LEAVE_CODES = ['03', '07', '11', '10', '12'];

    private const CAME = ['present', 'late', 'incomplete'];

    private const NOT_EXPECTED = ['off', 'holiday', 'pending'];

    /** @var array<string, Collection> */
    private array $cache = [];

    /** @return Collection<int, Employee> คนที่ต้องสแกน (รวมคนพ้นสภาพ เพื่อให้สถิติย้อนหลังครบ) keyed ด้วย id */
    public function people(): Collection
    {
        return $this->cache['people'] ??= Employee::with('department')->get()->filter->requiresScan()->keyBy('id');
    }

    /** แถวรายวันของช่วง — กรองหน่วยงาน/ประเภทการจ้างได้ */
    public function days(CarbonInterface $from, CarbonInterface $to, ?int $department = null, ?string $type = null): Collection
    {
        $people = $this->people()
            ->when($department, fn (Collection $c) => $c->where('department_id', $department))
            ->when($type, fn (Collection $c) => $c->where('employment_type', $type));
        $rows = $this->cache[$from->toDateString().'|'.$to->toDateString()] ??= AttendanceDay::query()
            ->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)->orderBy('work_date')
            ->toBase()->get(['employee_id', 'work_date', 'status', 'late_minutes', 'ot_minutes', 'worked_minutes', 'leave_type_id'])
            ->each(fn (object $r) => $r->work_date = substr((string) $r->work_date, 0, 10));

        return $rows->filter(fn (object $r) => $people->has($r->employee_id))->values();
    }

    public function isUnplanned(object $row): bool
    {
        $this->cache['unplanned'] ??= LeaveType::whereIn('code', self::UNPLANNED_LEAVE_CODES)->pluck('id');

        return $row->status === 'absent' || ($row->status === 'leave' && $this->cache['unplanned']->contains($row->leave_type_id));
    }

    /**
     * @return array{expected: int, came: int, late: int, unplanned: int, ot_hours: float, attendance: ?float, late_rate: ?float, unplanned_rate: ?float, ot_share: ?float}
     *                                                                                                                                                                      อัตรา = null เมื่อไม่มีข้อมูลให้หาร
     */
    public function summarize(iterable $rows): array
    {
        $s = ['expected' => 0, 'came' => 0, 'late' => 0, 'unplanned' => 0, 'ot' => 0, 'worked' => 0];
        foreach ($rows as $r) {
            $s['ot'] += (int) $r->ot_minutes;
            $s['worked'] += (int) $r->worked_minutes;
            if (in_array($r->status, self::NOT_EXPECTED, true)) {
                continue;
            }
            $s['expected']++;
            $s['came'] += (int) in_array($r->status, self::CAME, true);
            $s['late'] += (int) ($r->status === 'late');
            $s['unplanned'] += (int) $this->isUnplanned($r);
        }

        return [
            'expected' => $s['expected'], 'came' => $s['came'], 'late' => $s['late'], 'unplanned' => $s['unplanned'],
            'ot_hours' => round($s['ot'] / 60, 1),
            'attendance' => self::pct($s['came'], $s['expected']),       // วันมาทำงาน ÷ วันทำงานตามกำหนด
            'late_rate' => self::pct($s['late'], $s['came']),            // ครั้งที่สาย ÷ วันมาทำงาน
            'unplanned_rate' => self::pct($s['unplanned'], $s['expected']), // ขาดงาน ลาป่วย ลากิจฉุกเฉิน ÷ วันทำงานตามกำหนด
            'ot_share' => self::pct($s['ot'], $s['worked']),
        ];
    }

    public static function pct(int|float $part, int|float $whole): ?float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : null;
    }

    /** 'ok' | 'warn' | 'bad' | 'none' ตามเกณฑ์ใน LIMITS */
    public static function grade(string $metric, ?float $value): string
    {
        if ($value === null) {
            return 'none';
        }
        [$warn, $bad] = (array) self::LIMITS[$metric] + [1 => INF];
        if ($metric === 'attendance') {
            return $value >= $warn ? 'ok' : ($value >= $warn - 2 ? 'warn' : 'bad');
        }

        return $value > $bad ? 'bad' : ($value > $warn ? 'warn' : 'ok');
    }

    /** @return array<string, array> 'Y-m' => summarize() ของ 12 เดือนล่าสุด (เดือนปัจจุบันนับถึงวันนี้) */
    public function byMonth(?int $department = null, ?string $type = null): array
    {
        $from = CarbonImmutable::today()->startOfMonth()->subMonths(11);
        $groups = $this->days($from, today(), $department, $type)->groupBy(fn (object $r) => substr($r->work_date, 0, 7));

        return collect(range(0, 11))->mapWithKeys(fn (int $i) => [
            $from->addMonths($i)->format('Y-m') => $this->summarize($groups->get($from->addMonths($i)->format('Y-m'), [])),
        ])->all();
    }

    /** จำนวนพนักงาน ณ วันนั้น (ทั้งบริษัท รวมคนที่ไม่ต้องสแกน) */
    public function headcount(CarbonInterface $at, ?int $department = null): int
    {
        return ($this->cache['all'] ??= Employee::get(['id', 'department_id', 'status', 'start_date', 'end_date']))
            ->when($department, fn (Collection $c) => $c->where('department_id', $department))
            ->filter(fn (Employee $e) => (! $e->start_date || $e->start_date->lte($at)) && ($e->end_date ? $e->end_date->gt($at) : $e->status !== 'resigned'))
            ->count();
    }

    /** อัตราลาออก 12 เดือน ณ วันนั้น: ผู้พ้นสภาพใน 12 เดือน ÷ จำนวนพนักงานเฉลี่ย (ต้นช่วง + ปลายช่วง) ÷ 2 */
    public function turnover(?CarbonInterface $at = null, ?int $department = null): ?float
    {
        $at = CarbonImmutable::parse($at ?? today());
        $this->headcount($at);
        $left = $this->cache['all']->when($department, fn (Collection $c) => $c->where('department_id', $department))
            ->filter(fn (Employee $e) => $e->end_date && $e->end_date->gt($at->subYear()) && $e->end_date->lte($at))->count();

        return self::pct($left, ($this->headcount($at, $department) + $this->headcount($at->subYear(), $department)) / 2);
    }

    /**
     * จัดอันดับมาสาย 3 เดือนล่าสุด เทียบ 3 เดือนก่อนหน้า
     *
     * @return Collection<int, array{employee: Employee, times: int, minutes: int, over: int, change: int}>
     */
    public function lateRanking(): Collection
    {
        $today = CarbonImmutable::today();
        $late = app(LateService::class);
        $before = $this->days($today->subMonths(6), $today->subMonths(3)->subDay())->where('status', 'late')->countBy('employee_id');

        return $this->days($today->subMonths(3), $today)->where('status', 'late')->groupBy('employee_id')
            ->map(fn (Collection $rows, int $id) => [
                'employee' => $this->people()[$id],
                'times' => $rows->count(),
                'minutes' => (int) $rows->sum('late_minutes'),
                // ส่วนเกินอนุโลมรายเดือน (HR.008) — คิดตามเดือนปฏิทิน ไม่ใช่รอบตัดยอด
                'over' => $rows->groupBy(fn (object $r) => substr($r->work_date, 0, 7))->sum(fn (Collection $m) => $late->excess((int) $m->sum('late_minutes'))),
                'change' => $rows->count() - ($before[$id] ?? 0),
            ])->sortByDesc(fn (array $r) => [$r['times'], $r['minutes']])->values();
    }

    /**
     * Bradford Factor 52 สัปดาห์ = ครั้ง² × วัน — "ครั้ง" คือช่วงขาด/ลาไม่วางแผนที่ต่อเนื่องกันในวันทำงาน
     *
     * @return Collection<int, array{employee: Employee, spells: int, days: int, score: int}>
     */
    public function bradford(): Collection
    {
        return $this->days(CarbonImmutable::today()->subWeeks(52), today())
            ->reject(fn (object $r) => in_array($r->status, self::NOT_EXPECTED, true))->groupBy('employee_id')
            ->map(function (Collection $rows, int $id) {
                [$spells, $days, $inSpell] = [0, 0, false];
                foreach ($rows as $r) {
                    $off = $this->isUnplanned($r);
                    $spells += (int) ($off && ! $inSpell);
                    $days += (int) $off;
                    $inSpell = $off;
                }

                return ['employee' => $this->people()[$id], 'spells' => $spells, 'days' => $days, 'score' => $spells ** 2 * $days];
            })->where('score', '>', 0)->sortByDesc('score')->values();
    }

    /**
     * OT และวันทำงานติดต่อกันของ 7 วันล่าสุดที่มีข้อมูล
     *
     * @return array{from: ?CarbonInterface, to: ?CarbonInterface, rows: Collection<int, array{employee: Employee, hours: float, streak: int, state: string}>}
     */
    public function workload(): array
    {
        $last = $this->days(CarbonImmutable::today()->subDays(13), today())->max('work_date');
        if (! $last) {
            return ['from' => null, 'to' => null, 'rows' => collect()];
        }
        $to = CarbonImmutable::parse($last);
        $rows = $this->days($to->subDays(13), $to)->groupBy('employee_id')->map(function (Collection $days, int $id) use ($to) {
            $streak = 0;
            foreach ($days->sortByDesc('work_date') as $r) {   // นับย้อนจากวันล่าสุดจนเจอวันที่ไม่ได้มา
                if (! in_array($r->status, self::CAME, true) && ! (int) $r->ot_minutes) {
                    break;
                }
                $streak++;
            }
            $hours = round($days->where('work_date', '>', $to->subDays(7)->toDateString())->sum('ot_minutes') / 60, 1);

            return ['employee' => $this->people()[$id], 'hours' => $hours, 'streak' => $streak, 'state' => match (true) {
                $hours > self::OT_WEEK_CAP => 'over',
                $streak > 6 => 'streak',
                $hours >= 30 => 'near',
                default => 'ok',
            }];
        });

        return ['from' => $to->subDays(6), 'to' => $to, 'rows' => $rows->sortByDesc('hours')->values()];
    }

    /**
     * OT โฟร์แมนเทียบ OT คนงาน รายเดือนต่อไซต์ 12 เดือนล่าสุด — ชั่วโมงล้วน
     * โฟร์แมน = พนักงานที่ชื่อตำแหน่งมีคำว่า "โฟร์แมน"; OT ตามสแกน + OT ที่อนุมัติ จาก ScanSheet นับเข้าไซต์ของหน่วยงานที่สังกัดในวันนั้น
     * คนงาน = ยอดที่ดึงจาก ADMS (adms_site_ot) จับคู่ด้วย sites.adms_site; ไซต์ ADMS ที่ยังไม่จับคู่แสดงแยกแถว (unmapped)
     *
     * @return array<string, array<string, array{site: string, unmapped: bool, foremen: int, foreman_ot: float, foreman_ot_approved: float, workers: int, ot_workers: int, worker_ot: float}>> 'Y-m' => ไซต์ => แถว
     */
    public function siteOvertime(User $viewer): array
    {
        $from = CarbonImmutable::today()->startOfMonth()->subMonths(11);
        $months = array_fill_keys(array_map(fn (int $i) => $from->addMonths($i)->format('Y-m'), range(0, 11)), []);
        $blank = ['unmapped' => false, 'foremen' => [], 'foreman_ot' => 0, 'foreman_ot_approved' => 0, 'workers' => 0, 'ot_workers' => 0, 'worker_ot' => 0.0];

        $foremen = Employee::whereHas('position', fn ($q) => $q->where('name', 'like', '%โฟร์แมน%'))->pluck('id')->all();
        $departments = Department::with('site')->get()->keyBy('id');
        $moves = DepartmentMove::whereIn('employee_id', $foremen)->orderByDesc('effective_date')->orderByDesc('id')->get()->groupBy('employee_id');
        // ไม่มีโฟร์แมน = ไม่เรียก ScanSheet (รายการว่างจะกลายเป็น "ทุกคน")
        foreach ($foremen ? app(ScanSheet::class)->rows($viewer, $from, CarbonImmutable::today(), null, $foremen) : [] as $row) {
            $employee = $row['employee'];
            foreach ($row['days'] as $date => $day) {
                // หน่วยงานของวันนั้น = ย้อนการย้ายที่มีผลหลังวันนั้นกลับไป
                $department = $employee->department_id;
                foreach ($moves[$employee->id] ?? [] as $move) {
                    if ($move->effective_date->toDateString() <= $date) {
                        break;
                    }
                    $department = $move->from_department_id;
                }
                $site = ($departments[$department]?->site ?? $employee->site)?->name ?? 'ไม่ระบุไซต์';
                $cell = &$months[substr($date, 0, 7)][$site];
                $cell ??= ['site' => $site] + $blank;
                $cell['foremen'][$employee->id] = true;
                $cell['foreman_ot'] += $day['ot'];
                $cell['foreman_ot_approved'] += $day['ot_approved'];
                unset($cell);
            }
        }

        $mapped = Site::whereNotNull('adms_site')->pluck('name', 'adms_site');
        foreach (DB::table('adms_site_ot')->where('month', '>=', $from->format('Y-m'))->get() as $r) {
            if (! isset($months[$r->month])) {
                continue;
            }
            $site = $mapped[$r->site] ?? "{$r->site} (ADMS)";
            $cell = &$months[$r->month][$site];
            $cell ??= ['site' => $site] + $blank;
            $cell = ['unmapped' => ! isset($mapped[$r->site]), 'workers' => (int) $r->workers, 'ot_workers' => (int) $r->ot_workers, 'worker_ot' => (float) $r->ot_hours] + $cell;
            unset($cell);
        }

        return array_map(fn (array $sites) => array_map(fn (array $c) => [
            'foremen' => count($c['foremen']), 'foreman_ot' => round($c['foreman_ot'] / 60, 1), 'foreman_ot_approved' => round($c['foreman_ot_approved'] / 60, 1),
        ] + $c, $sites), $months);
    }

    /**
     * ความเร็วการอนุมัติรายผู้อนุมัติ 30 วันล่าสุด (ใบลา ใบบันทึกเวลา OT) — เวลานับจากยื่น หรือจากลำดับ 1 ผ่าน ถ้าเป็นลำดับ 2
     *
     * @return Collection<int, array{name: string, items: int, median: float, within24: float, waiting: int}>
     */
    public function approvalSpeed(): Collection
    {
        $hours = collect();   // [user_id => [ชั่วโมง, ...]]
        $add = fn (?int $user, $from, $to) => $user && $from && $to ? $hours->put($user, [...$hours->get($user, []), CarbonImmutable::parse($from)->diffInMinutes($to) / 60]) : null;
        $since = now()->subDays(30);
        $at = fn ($value) => $value ? CarbonImmutable::parse($value) : null;
        foreach ([LeaveRequest::class, TimeAdjustment::class, OtRequest::class] as $model) {
            foreach ($model::where('updated_at', '>=', $since)->get() as $r) {
                [$first, $decided] = [$at($r->approved1_at), in_array($r->status, ['approved', 'rejected'], true) ? $at($r->decided_at) : null];
                if ($first?->gte($since)) {
                    $add($r->approved1_by, $r->created_at, $first);
                }
                // คนเดียวกันอนุมัติทั้งสองลำดับในครั้งเดียว = นับครั้งเดียว (ที่ลำดับ 1)
                if ($decided?->gte($since) && ! ($first && $r->approved1_by === $r->decided_by && $first->eq($decided))) {
                    $add($r->decided_by, $first ?? $r->created_at, $decided);
                }
            }
        }
        $users = User::whereIn('id', $hours->keys())->get()->keyBy('id');

        return $hours->map(fn (array $list, int $id) => [
            'name' => $users[$id]?->name ?? '—',
            'items' => count($list),
            'median' => round(collect($list)->median(), 1),
            'within24' => self::pct(collect($list)->filter(fn (float $h) => $h <= 24)->count(), count($list)),
            'waiting' => isset($users[$id]) ? LeaveRequest::awaiting($users[$id])->count() + TimeAdjustment::awaiting($users[$id])->count() + OtRequest::awaiting($users[$id])->count() : 0,
        ])->sortByDesc('median')->values();
    }
}
