<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\DailyTime;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Models\Department;
use App\Models\Employee;
use App\Services\ScanSheet;
use App\Support\HrRules;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/**
 * "ตารางเวลา" — ตารางตัวเลขอ่านจากสแกนดิบ + ใบลา + ใบขอ OT (ดู ScanSheet)
 *  รายวัน: ทุกคนในวันเดียว แยกหน่วยงาน กรองด้วยแท็บ · ทั้งรอบ: สรุปรายคนก่อนทำเงินเดือน · รายคน: ทุกวันของรอบ
 */
class AttendanceTimeline extends Page
{
    private const DAY_TABS = ['' => 'ทั้งหมด', 'follow' => 'ต้องตาม', 'late' => 'สาย', 'part' => 'สแกนไม่ครบ', 'none' => 'ไม่มีสแกน', 'early' => 'ออกก่อน', 'ot' => 'OT', 'leave' => 'ลา', 'off' => 'หยุด'];

    private const CYCLE_TABS = ['' => 'ทั้งหมด', 'check' => 'มีวันต้องตรวจ', 'late' => 'สายเกินอนุโลม', 'ot' => 'มี OT'];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static ?string $cluster = DailyTime::class;

    protected static ?string $navigationLabel = 'ตารางเวลา';

    protected static ?string $title = 'ตารางเวลา';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.attendance-timeline';

    #[Url]
    public string $date = '';

    /** day | cycle */
    #[Url]
    public string $mode = 'day';

    /** งวดเดือน Y-m (รอบ 26–25) */
    #[Url]
    public string $period = '';

    #[Url]
    public string $department = '';

    #[Url]
    public string $tab = '';

    /** id พนักงานที่เปิดดูรายคน */
    #[Url]
    public string $person = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        // มีประโยชน์เมื่อดูแลมากกว่าตัวเอง (พนักงานทั่วไปเห็นเวลาของตัวเองในหน้าลงเวลา)
        return (bool) ($user?->can('attendance.view') && $user->dataScope() !== 'self');
    }

    public function mount(): void
    {
        $this->date = $this->day()->toDateString();
        $this->period = $this->periodStart()->format('Y-m');
    }

    public function day(): CarbonImmutable
    {
        $parsed = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $this->date), null, false);

        return ($parsed ?: CarbonImmutable::today())->min(CarbonImmutable::today());
    }

    /** วันแรกของ "เดือนงวด" ที่เลือก — ไม่เลยงวดปัจจุบัน */
    public function periodStart(): CarbonImmutable
    {
        $current = CarbonImmutable::create(...[...app(HrRules::class)->cycleOf(CarbonImmutable::today()), 1]);
        $parsed = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m', $this->period), null, false);

        return ($parsed ?: $current)->min($current);
    }

    /** งวดปัจจุบัน Y-m */
    public function currentPeriod(): string
    {
        return vsprintf('%04d-%02d', app(HrRules::class)->cycleOf(CarbonImmutable::today()));
    }

    public function setMode(string $mode): void
    {
        // สลับไปทั้งรอบ: เปิดรอบของวันที่กำลังดู
        if ($mode === 'cycle' && $this->mode !== 'cycle') {
            [$year, $month] = app(HrRules::class)->cycleOf($this->day());
            $this->period = sprintf('%04d-%02d', $year, $month);
        }
        $this->mode = $mode === 'cycle' ? 'cycle' : 'day';
        $this->tab = '';
        $this->person = '';
    }

    public function openPerson(int $id): void
    {
        if ($this->mode === 'day') {
            [$year, $month] = app(HrRules::class)->cycleOf($this->day());
            $this->period = sprintf('%04d-%02d', $year, $month);
        }
        $this->person = (string) $id;
    }

    /** จากหน้ารายคน/ทั้งรอบ กลับไปดูทุกคนในวันนั้น */
    public function openDay(string $date): void
    {
        $this->date = $date;
        $this->date = $this->day()->toDateString();
        $this->mode = 'day';
        $this->tab = '';
        $this->person = '';
    }

    /** @return Collection<int, string> */
    public function departmentOptions(): Collection
    {
        return Department::whereIn('id', Employee::withTrashed()->visibleTo(auth()->user())->whereNotNull('department_id')->select('department_id'))
            ->orderBy('code')->get()->mapWithKeys(fn (Department $d) => [$d->id => trim("{$d->code} {$d->name}")]);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function cycleRange(): array
    {
        return app(HrRules::class)->cycle($this->periodStart()->year, $this->periodStart()->month);
    }

    private function departmentId(): ?int
    {
        return ctype_digit($this->department) ? (int) $this->department : null;
    }

    /** @return array{groups: Collection, tabs: array, count: int} */
    public function daySheet(): array
    {
        $day = $this->day();
        $rows = app(ScanSheet::class)->rows(auth()->user(), $day, $day, $this->departmentId())
            ->map(fn (array $row) => [...$row, 'd' => $row['days'][$day->toDateString()]]);

        return $this->tabbed($rows, self::DAY_TABS, fn (array $row, string $tab) => match ($tab) {
            'follow' => array_intersect(ScanSheet::FOLLOW, $row['d']['flags']) !== [],
            'ot' => $row['d']['ot'] > 0,
            'leave' => $row['d']['status'] === 'leave' || $row['d']['leave_days'] > 0,
            'off' => $row['d']['status'] === 'off',
            default => in_array($tab, $row['d']['flags'], true),
        }, ['follow', 'late', 'none']);
    }

    /** @return array{groups: Collection, tabs: array, count: int} คนที่มีวันต้องตรวจขึ้นก่อน */
    public function cycleSheet(): array
    {
        $grace = (int) app(HrRules::class)->get('late_grace_minutes');
        $rows = app(ScanSheet::class)->cycle(auth()->user(), $this->periodStart()->year, $this->periodStart()->month, $this->departmentId());

        return $this->tabbed($rows, self::CYCLE_TABS, fn (array $row, string $tab) => match ($tab) {
            'check' => $row['sum']['check'] > 0,
            'late' => $row['sum']['late'] > $grace,
            'ot' => $row['sum']['ot'] > 0,
            default => true,
        }, ['check']);
    }

    private function tabbed(Collection $rows, array $tabs, \Closure $matches, array $always): array
    {
        $counts = collect($tabs)->map(fn (string $label, string $tab) => [
            'label' => $label,
            'count' => $tab === '' ? $rows->count() : $rows->filter(fn (array $row) => $matches($row, $tab))->count(),
        ])->filter(fn (array $item, string $tab) => $tab === '' || $item['count'] > 0 || in_array($tab, $always, true) || $tab === $this->tab);
        $shown = $this->tab !== '' && isset($tabs[$this->tab]) ? $rows->filter(fn (array $row) => $matches($row, $this->tab)) : $rows;

        return ['groups' => $shown->groupBy('department'), 'rows' => $shown->values(), 'tabs' => $counts->all(), 'count' => $shown->count()];
    }

    /** รายคน: ทุกวันของรอบ (null = ไม่พบ / ไม่อยู่ในขอบเขตข้อมูลของผู้ดู) */
    public function personSheet(): ?array
    {
        return ctype_digit($this->person)
            ? app(ScanSheet::class)->cycle(auth()->user(), $this->periodStart()->year, $this->periodStart()->month, null, (int) $this->person)->first()
            : null;
    }

    public function personName(): ?string
    {
        $employee = ctype_digit($this->person) ? Employee::visibleTo(auth()->user())->find((int) $this->person) : null;

        return $employee ? trim("{$employee->first_name} {$employee->last_name}").($employee->nickname ? " ({$employee->nickname})" : '') : null;
    }

    public function employeeUrl(int $id): ?string
    {
        return auth()->user()->can('employee.view') ? EmployeeResource::getUrl('view', ['record' => $id]) : null;
    }
}
