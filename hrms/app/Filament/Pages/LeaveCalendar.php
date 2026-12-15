<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Support\EditMode;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\HolidayMove;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\WorkScheduleDay;
use App\Services\AttendanceProcessor;
use App\Services\WorkSchedule;
use App\Support\HrRules;
use App\Support\ThaiDate;
use BackedEnum;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * ปฏิทินลา — มุมมองหลัก = ปฏิทินรายเดือน: แต่ละวันแสดงชื่อคนที่ลา กดชื่อไปหน้าพนักงาน (สถิติการลา/ประวัติ)
 * มุมมองรอง = แท่งรายคน (แถว = คน, แกน = วันที่) สำหรับดูช่วงลาที่ซ้อนกันก่อนอนุมัติ
 * แผงขวา = วันหยุดประจำปีของปีที่กำลังดู (เพิ่ม/แก้/ลบ) + ย้ายวันหยุดรายคน — รวมหน้า "วันหยุดประจำปี" เดิมมาไว้ที่นี่
 */
class LeaveCalendar extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDateRange;

    protected static string|UnitEnum|null $navigationGroup = 'ดูข้อมูล: เวลาและการลา';

    protected static ?string $navigationLabel = 'ปฏิทินลาและวันหยุด';

    protected static ?string $title = 'ปฏิทินลาและวันหยุด';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.leave-calendar';

    #[Url]
    public string $month = '';

    /** grid = ปฏิทินรายเดือน (ค่าเริ่มต้น) | bars = แท่งรายคน */
    #[Url]
    public string $view_mode = 'grid';

    /** ตัวกรอง: id หน่วยงาน / id ประเภทลา ('' = ทั้งหมด) */
    #[Url]
    public string $department = '';

    #[Url]
    public string $type = '';

    /** โหมดแก้ไข (เมนู "วันหยุดประจำปี" ในตั้งค่า) — ดู EditMode; โหมดดูไม่มีปุ่มเพิ่ม/แก้/ย้ายวันหยุด */
    #[Url(except: false)]
    public bool $edit = false;

    private ?Collection $weeksCache = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('leave.view') ?? false;
    }

    public static function getNavigationItems(): array
    {
        return EditMode::navigation(parent::getNavigationItems(), static::getRouteName(),
            NavigationItem::make('วันหยุดประจำปี')->group('ตั้งค่า')->icon(Heroicon::OutlinedCalendarDays)->sort(4)
                ->url(static::getUrl(['edit' => 1]))
                ->visible(fn () => auth()->user()->can('holiday.update') || auth()->user()->can('holiday.create')));
    }

    public function mount(): void
    {
        $this->month = $this->start()->format('Y-m');
    }

    public function start(): CarbonImmutable
    {
        return rescue(fn () => CarbonImmutable::createFromFormat('!Y-m', $this->month), null, false) ?: CarbonImmutable::today()->startOfMonth();
    }

    /** @return Collection<int, string> id → "D001 ชื่อหน่วยงาน" เฉพาะหน่วยงานที่ผู้ดูมีสิทธิ์เห็นพนักงาน */
    public function departmentOptions(): Collection
    {
        return Department::whereIn('id', Employee::withTrashed()->visibleTo(auth()->user())->whereNotNull('department_id')->select('department_id'))
            ->orderBy('code')->get()->mapWithKeys(fn (Department $d) => [$d->id => trim("{$d->code} {$d->name}")]);
    }

    /** @return Collection<int, string> */
    public function typeOptions(): Collection
    {
        return LeaveType::orderBy('code')->pluck('name', 'id');
    }

    /** @return Collection<int, array{day: int, dow: string, off: bool, today: bool}> */
    public function days(): Collection
    {
        $start = $this->start();
        $holidays = Holiday::whereBetween('date', [$start, $start->endOfMonth()])->pluck('date')->map->day->flip();

        return collect(range(1, $start->daysInMonth))->map(function (int $d) use ($start, $holidays) {
            $date = $start->setDay($d);

            return ['day' => $d, 'dow' => $date->locale('th')->minDayName, 'off' => $date->isSunday() || $holidays->has($d), 'today' => $date->isToday()];
        });
    }

    /** ใบลา (อนุมัติแล้ว + รออนุมัติ) ที่คาบเกี่ยวช่วงวันที่ เฉพาะพนักงานในขอบเขตข้อมูลของผู้ดู + ตัวกรองบนหน้า */
    private function requests(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $employees = Employee::withTrashed()->visibleTo(auth()->user())
            ->when(ctype_digit($this->department), fn ($query) => $query->where('department_id', (int) $this->department));

        return LeaveRequest::with(['leaveType', 'employee.department', 'employee.shift'])
            ->whereIn('status', ['approved', 'pending'])
            ->whereIn('employee_id', $employees->select('id'))
            ->when(ctype_digit($this->type), fn ($query) => $query->where('leave_type_id', (int) $this->type))
            ->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)
            ->orderBy('start_date')->get();
    }

    /**
     * สรุปของเดือนที่แสดง (นับจากช่องวันในเดือน ไม่นับวันหยุด): คนที่ลา, วันลารวม, ใบที่รออนุมัติ, และรายชื่อคนที่ลาวันนี้
     *
     * @return array{people: int, days: float, pending: int, today: ?Collection}
     */
    public function summary(): array
    {
        $days = $this->weeks()->flatten(1)->where('in_month', true);
        $entries = $days->pluck('entries')->flatten(1);
        $today = $days->firstWhere('today', true);

        return [
            'people' => $entries->pluck('employee_id')->unique()->count(),
            'days' => (float) $entries->sum('weight'),
            'pending' => $entries->where('status', 'pending')->pluck('id')->unique()->count(),
            'today' => $today ? $today['entries'] : null,
        ];
    }

    /** วันในเดือนที่มีคนลาหรือเป็นวันหยุดบริษัท — ใช้เป็นรายการรายวันบนจอแคบ */
    public function agenda(): Collection
    {
        return $this->weeks()->flatten(1)
            ->filter(fn (array $day) => $day['in_month'] && ($day['entries']->isNotEmpty() || $day['holiday'] || $day['moves']->isNotEmpty()))->values();
    }

    /**
     * ปฏิทินรายเดือน: สัปดาห์ (จันทร์–อาทิตย์) → วัน → รายชื่อคนที่ลาวันนั้น (กดชื่อ = เปิดหน้าพนักงานดูสถิติการลา)
     *
     * @return Collection<int, Collection<int, array{date: CarbonImmutable, in_month: bool, off: bool, holiday: ?string, today: bool, entries: Collection}>>
     */
    public function weeks(): Collection
    {
        if ($this->weeksCache) {
            return $this->weeksCache;
        }
        $start = $this->start();
        $end = $start->endOfMonth()->startOfDay();
        $gridStart = $start->startOfWeek(CarbonImmutable::MONDAY);
        $gridEnd = $end->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay();

        $holidays = Holiday::whereDate('date', '>=', $gridStart)->whereDate('date', '<=', $gridEnd)->get()
            ->keyBy(fn (Holiday $holiday) => $holiday->date->toDateString());
        $requests = $this->requests($gridStart, $gridEnd);
        $moves = $this->movesBetween($gridStart, $gridEnd);
        $processor = app(AttendanceProcessor::class);
        $schedule = app(WorkSchedule::class);
        $schedule->preload($requests->pluck('employee_id')->unique(), $gridStart, $gridEnd);
        $canOpen = auth()->user()->can('employee.view');

        $days = collect();
        for ($date = $gridStart; $date->lte($gridEnd); $date = $date->addDay()) {
            $key = $date->toDateString();
            $entries = $requests
                ->filter(fn (LeaveRequest $request) => $request->start_date->lte($date) && $request->end_date->gte($date))
                // วันหยุดประจำสัปดาห์ตามกะ/วันหยุดบริษัทไม่นับเป็นวันลา ยกเว้นประเภทที่นับตามปฏิทิน (ลาคลอด)
                ->filter(function (LeaveRequest $request) use ($date, $holidays, $key, $processor, $schedule) {
                    if ($request->leaveType?->count_calendar_days) {
                        return true;
                    }
                    $shift = $request->employee ? $processor->shiftFor($request->employee) : null;

                    return $request->employee && $schedule->kind($request->employee, $date, $shift, (bool) $holidays->get($key)?->appliesTo($request->employee)) === 'work';
                })
                ->map(fn (LeaveRequest $request) => [
                    'id' => $request->id,
                    'employee_id' => $request->employee_id,
                    // น้ำหนักของวันนี้ในยอดวันลา: เต็มวัน 1, ครึ่งวัน 0.5, รายชั่วโมง = เศษวันของใบนั้น
                    'weight' => match ($request->day_part) {
                        'full' => 1.0,
                        'am', 'pm' => 0.5,
                        default => min(1.0, (float) $request->days),
                    },
                    'name' => trim(($request->employee?->first_name ?? '?').($request->employee?->nickname ? " ({$request->employee->nickname})" : '')),
                    'code' => $request->employee?->employee_code,
                    'type' => $request->leaveType?->name ?? 'ลา',
                    'part' => $request->day_part === 'full' ? null : LeaveRequest::DAY_PARTS[$request->day_part],
                    'part_key' => $request->day_part,
                    'status' => $request->status,
                    'paid' => (bool) $request->leaveType?->is_paid,
                    'url' => $canOpen && $request->employee ? EmployeeResource::getUrl('leave', ['record' => $request->employee]) : null,
                ])
                // รออนุมัติขึ้นก่อน (สิ่งที่ต้องตัดสินใจ) แล้วเรียงตามรหัสพนักงาน
                ->sortBy(fn (array $entry) => ($entry['status'] === 'pending' ? '0' : '1').$entry['code'])->values();

            $days->push([
                'date' => $date,
                'label' => $date->locale('th')->dayName.' '.$date->day.' '.ThaiDate::SHORT[$date->month],
                'in_month' => $date->month === $start->month,
                'off' => $date->isSunday() || $holidays->has($key),
                'holiday' => $holidays->get($key)?->label(),
                'holiday_id' => $holidays->get($key)?->id,
                'moves' => $moves->flatMap(fn (HolidayMove $move) => array_filter([
                    $move->from_date->toDateString() === $key ? ['label' => 'ย้ายไปหยุด '.self::shortDate($move->to_date), 'count' => $move->employees_count] : null,
                    $move->to_date->toDateString() === $key ? ['label' => 'หยุดแทน '.self::shortDate($move->from_date), 'count' => $move->employees_count] : null,
                ]))->values(),
                'today' => $date->isToday(),
                'entries' => $entries,
            ]);
        }

        return $this->weeksCache = $days->chunk(7)->map->values();
    }

    /** @return Collection<string, Collection<int, array>> หน่วยงาน → แถวพนักงาน (แต่ละแถวมีแท่งลาได้หลายแท่ง) */
    public function groups(): Collection
    {
        $start = $this->start();
        $end = $start->endOfMonth()->startOfDay();
        $daysInMonth = $start->daysInMonth;

        $requests = $this->requests($start, $end);

        return $requests->groupBy('employee_id')->map(function (Collection $items) use ($start, $end, $daysInMonth) {
            $employee = $items->first()->employee;

            return [
                'employee' => $employee,
                'days' => (float) $items->where('status', 'approved')->sum('days'),
                'bars' => $items->map(function (LeaveRequest $request) use ($start, $end, $daysInMonth) {
                    $from = CarbonImmutable::parse($request->start_date)->max($start)->day;
                    $to = CarbonImmutable::parse($request->end_date)->min($end)->day;
                    $half = $request->day_part !== 'full';

                    return [
                        'left' => round(($from - 1 + ($request->day_part === 'pm' ? 0.5 : 0)) / $daysInMonth * 100, 3),
                        'width' => round(($to - $from + ($half ? 0.5 : 1)) / $daysInMonth * 100, 3),
                        'status' => $request->status,
                        'paid' => (bool) $request->leaveType?->is_paid,
                        'label' => ($request->leaveType?->name ?? 'ลา').' '.$request->start_date->format('j/n')
                            .($request->start_date->equalTo($request->end_date) ? '' : '–'.$request->end_date->format('j/n'))
                            ." ({$request->days} วัน".($request->status === 'pending' ? ' · รออนุมัติ' : '').')',
                    ];
                })->values(),
            ];
        })
            ->sortBy(fn (array $row) => $row['employee']?->employee_code)
            ->groupBy(fn (array $row) => $row['employee']?->department ? "{$row['employee']->department->code} {$row['employee']->department->name}" : 'ยังไม่ระบุหน่วยงาน')
            ->sortKeys();
    }

    // ---------- วันหยุดประจำปี (แผงขวา) ----------

    public static function shortDate(CarbonInterface $date): string
    {
        return $date->locale('th')->minDayName.' '.$date->day.' '.ThaiDate::SHORT[$date->month];
    }

    public function shiftYear(int $years): void
    {
        $this->month = $this->start()->addYears($years)->format('Y-m');
    }

    public function goMonth(int $month): void
    {
        $this->month = $this->start()->setMonth(max(1, min(12, $month)))->format('Y-m');
    }

    public function canEditHolidays(): bool
    {
        return $this->edit && (auth()->user()?->can('holiday.update') ?? false);
    }

    public function canAddHolidays(): bool
    {
        return $this->edit && (auth()->user()?->can('holiday.create') ?? false);
    }

    /**
     * วันหยุดของปีที่กำลังดู จัดตามเดือน — วันที่ผ่านแล้วจาง, วันหยุดถัดไปเน้น
     *
     * @return Collection<int, Collection<int, array{id: int, date: CarbonInterface, name: string, type: string, past: bool, next: bool}>>
     */
    public function holidayMonths(): Collection
    {
        $year = $this->start()->year;
        $today = CarbonImmutable::today();
        $list = Holiday::whereDate('date', '>=', "{$year}-01-01")->whereDate('date', '<=', "{$year}-12-31")->orderBy('date')->get();
        $next = $list->first(fn (Holiday $holiday) => $holiday->date->gte($today));

        return $list->map(fn (Holiday $holiday) => [
            'id' => $holiday->id,
            'date' => $holiday->date,
            'name' => $holiday->name,
            'type' => $holiday->type,
            'calendar' => $holiday->calendar,
            'past' => $holiday->date->lt($today),
            'next' => $next?->is($holiday) ?? false,
        ])->groupBy(fn (array $row) => $row['date']->month);
    }

    /** การย้ายวันหยุดของปีที่กำลังดู (นับเฉพาะคนที่ผู้ดูมีสิทธิ์เห็น) */
    public function holidayMoves(): Collection
    {
        $year = $this->start()->year;

        return $this->movesBetween(CarbonImmutable::create($year, 1, 1), CarbonImmutable::create($year, 12, 31));
    }

    private function movesBetween(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $visible = Employee::withTrashed()->visibleTo(auth()->user())->select('id');
        $within = fn ($query, string $column) => $query->whereDate($column, '>=', $from)->whereDate($column, '<=', $to);

        return HolidayMove::query()
            ->where(fn ($query) => $query->where(fn ($q) => $within($q, 'from_date'))->orWhere(fn ($q) => $within($q, 'to_date')))
            ->withCount(['employees' => fn ($query) => $query->whereIn('employees.id', $visible)])
            ->orderBy('from_date')->orderBy('id')->get()
            ->filter(fn (HolidayMove $move) => $move->employees_count > 0)->values();
    }

    private function refreshCalendar(): void
    {
        $this->weeksCache = null;
        app(WorkSchedule::class)->forget();
    }

    private function holidayFields(): array
    {
        return [
            DatePicker::make('date')->label('วันที่')->native(false)->displayFormat('d/m/Y')->required(),
            TextInput::make('name')->label('ชื่อวันหยุด')->required()->maxLength(255)->placeholder('เช่น วันสงกรานต์'),
            Select::make('type')->label('ประเภท')->options(Holiday::TYPES)->required()->default('public')->selectablePlaceholder(false),
            Select::make('calendar')->label('ใช้กับ')->options(Holiday::CALENDARS)->placeholder('ทั้งสำนักงานและไซต์งาน'),
        ];
    }

    /** วันเดียวมีวันหยุดได้รายการเดียว — ซ้ำ = แจ้งแล้วค้างหน้าต่างไว้ให้แก้ */
    private function guardHolidayDate(string $date, Action $action, ?int $ignoreId = null): void
    {
        $taken = Holiday::whereDate('date', $date)->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))->first();
        if ($taken) {
            Notification::make()->title('วันนี้มีวันหยุดอยู่แล้ว')->body("{$taken->name} (".$taken->date->format('d/m/Y').')')->danger()->send();
            $action->halt();
        }
    }

    public function addHolidayAction(): Action
    {
        return Action::make('addHoliday')->label('เพิ่มวันหยุด')
            ->visible(fn () => $this->canAddHolidays())
            ->modalHeading('เพิ่มวันหยุด')->modalSubmitActionLabel('บันทึกวันหยุด')->modalWidth('md')
            ->schema($this->holidayFields())
            ->action(function (array $data, Action $action) {
                abort_unless($this->canAddHolidays(), 403);
                $this->guardHolidayDate($data['date'], $action);
                $holiday = Holiday::create($data);
                $this->refreshCalendar();
                Notification::make()->title("เพิ่ม {$holiday->name} ".self::shortDate($holiday->date).' แล้ว')->success()->send();
            });
    }

    public function editHolidayAction(): Action
    {
        return Action::make('editHoliday')->label('แก้ไขวันหยุด')
            ->visible(fn () => $this->canEditHolidays())
            ->modalHeading('แก้ไขวันหยุด')->modalSubmitActionLabel('บันทึก')->modalWidth('md')
            ->schema($this->holidayFields())
            ->fillForm(function (array $arguments) {
                $holiday = Holiday::findOrFail($arguments['id']);

                return ['date' => $holiday->date->toDateString(), 'name' => $holiday->name, 'type' => $holiday->type, 'calendar' => $holiday->calendar];
            })
            ->extraModalFooterActions(fn (Action $action) => auth()->user()->can('holiday.delete')
                ? [$action->makeModalSubmitAction('remove', arguments: ['remove' => true])->label('ลบวันหยุดนี้')->color('danger')]
                : [])
            ->action(function (array $data, array $arguments, Action $action) {
                $holiday = Holiday::findOrFail($arguments['id']);
                if ($arguments['remove'] ?? false) {
                    abort_unless(auth()->user()->can('holiday.delete'), 403);
                    $holiday->delete();
                    $this->refreshCalendar();
                    Notification::make()->title("ลบ {$holiday->name} ".self::shortDate($holiday->date).' แล้ว')->success()->send();

                    return;
                }
                abort_unless($this->canEditHolidays(), 403);
                $this->guardHolidayDate($data['date'], $action, $holiday->id);
                $holiday->update($data);
                $this->refreshCalendar();
                Notification::make()->title("บันทึก {$holiday->name} ".self::shortDate($holiday->date).' แล้ว')->success()->send();
            });
    }

    // ---------- ย้ายวันหยุดรายคน ----------

    /** @return array<int, string> id → "รหัส ชื่อ (ชื่อเล่น) · หน่วยงาน" คนที่ยังทำงานอยู่ (+ คนที่อยู่ในการย้ายที่กำลังแก้) */
    private function moveCandidates(array $keep = []): array
    {
        return Employee::withTrashed()->with('department')
            ->where(fn ($query) => $query->where(fn ($q) => $q->whereNull('deleted_at')->where('status', '!=', 'resigned'))->orWhereIn('id', $keep))
            ->get()
            ->sortBy(fn (Employee $employee) => ($employee->department?->code ?? 'ZZZ').$employee->employee_code)
            ->mapWithKeys(fn (Employee $employee) => [$employee->id => trim("{$employee->employee_code} {$employee->first_name}".($employee->nickname ? " ({$employee->nickname})" : ''))
                .' · '.($employee->department?->short_name ?? 'ยังไม่ระบุหน่วยงาน')])->all();
    }

    /** คนที่ตารางงานเดิมบอกอยู่แล้วว่า "ทำงานวันหยุดเดิม และหยุดวันใหม่" (เช่นที่ HR ตั้งไว้ใน LegacyHR) */
    public function scheduledSwap(?string $from, ?string $to): array
    {
        if (! $from || ! $to) {
            return [];
        }
        $working = WorkScheduleDay::whereDate('date', $from)->where('kind', 'work')->pluck('employee_id');

        return WorkScheduleDay::whereDate('date', $to)->whereIn('kind', ['off', 'holiday'])->whereIn('employee_id', $working)
            ->pluck('employee_id')->map(fn ($id) => (int) $id)->all();
    }

    private function moveFields(array $keep = []): array
    {
        return [
            Grid::make(2)->schema([
                DatePicker::make('from_date')->label('วันหยุดเดิม (มาทำงานแทน)')->native(false)->displayFormat('d/m/Y')->required()->live(),
                DatePicker::make('to_date')->label('ย้ายไปหยุดวันที่')->native(false)->displayFormat('d/m/Y')->required()->different('from_date')->live(),
            ]),
            Select::make('departments')->label('เลือกทั้งหน่วยงาน')->multiple()->dehydrated(false)->live()
                ->options(fn () => Department::orderBy('code')->get()->mapWithKeys(fn (Department $d) => [$d->id => $d->short_name]))
                ->helperText('เลือกแล้วระบบติ๊กทุกคนในหน่วยงานนั้นให้ เอาออกรายคนได้ที่รายชื่อด้านล่าง')
                ->afterStateUpdated(fn (Set $set, ?array $state) => $set('employees', $state
                    ? Employee::whereIn('department_id', $state)->where('status', '!=', 'resigned')->pluck('id')->all()
                    : [])),
            CheckboxList::make('employees')->label('คนที่ย้ายวันหยุด')->required()->searchable()->bulkToggleable()->columns(2)
                ->options(fn () => $this->moveCandidates($keep))
                ->hintAction(Action::make('fromSchedule')->label('ติ๊กตามตารางงานที่มีอยู่')
                    ->action(function (Get $get, Set $set) {
                        $ids = $this->scheduledSwap($get('from_date'), $get('to_date'));
                        $set('employees', $ids);
                        Notification::make()->title($ids ? 'ติ๊กให้ '.count($ids).' คนที่ตารางงานเดิมทำงานวันหยุดเดิมและหยุดวันใหม่' : 'ไม่พบคนที่ตารางงานเดิมย้ายวันหยุดคู่นี้ — เลือกวันที่ทั้งสองช่องก่อน')
                            ->{$ids ? 'success' : 'warning'}()->send();
                    })),
            TextInput::make('note')->label('หมายเหตุ')->maxLength(200)->placeholder('เช่น หยุดยาวสิ้นปี'),
        ];
    }

    private function moveNotice(): string
    {
        return 'คนที่เลือกจะเป็นวันทำงานในวันหยุดเดิม และเป็นวันหยุดในวันใหม่ มีผลกับการลงเวลา การนับวันลา และตารางเวลา'
            .(HrRules::value('legacyhr_sync') ? ' · ปีนี้ LegacyHR ยังเป็นระบบหลัก — ตั้งในระบบนี้แล้วการดึงข้อมูลจะไม่ทับ แต่ควรตั้งใน LegacyHR ให้ตรงกันด้วย' : '');
    }

    public function moveHolidayAction(): Action
    {
        return Action::make('moveHoliday')->label('ย้ายวันหยุด')->color('gray')
            ->visible(fn () => $this->canEditHolidays())
            ->modalHeading('ย้ายวันหยุด')->modalDescription(fn () => $this->moveNotice())
            ->modalSubmitActionLabel('ย้ายวันหยุด')->modalWidth('2xl')
            ->schema(fn () => $this->moveFields())
            ->action(function (array $data) {
                abort_unless($this->canEditHolidays(), 403);
                $move = HolidayMove::apply($data['from_date'], $data['to_date'], array_map('intval', $data['employees']), $data['note'] ?? null, auth()->id());
                $this->refreshCalendar();
                Notification::make()->title('ย้ายวันหยุด '.count($data['employees']).' คน: '.self::shortDate($move->from_date).' → '.self::shortDate($move->to_date))->success()->send();
            });
    }

    public function editMoveAction(): Action
    {
        return Action::make('editMove')->label('แก้ไขการย้ายวันหยุด')
            ->visible(fn () => $this->canEditHolidays())
            ->modalHeading('แก้ไขการย้ายวันหยุด')->modalDescription(fn () => $this->moveNotice())
            ->modalSubmitActionLabel('บันทึก')->modalWidth('2xl')
            ->schema(fn (array $arguments) => $this->moveFields(HolidayMove::find($arguments['id'] ?? 0)?->employees()->pluck('employees.id')->all() ?? []))
            ->fillForm(function (array $arguments) {
                $move = HolidayMove::findOrFail($arguments['id']);

                return ['from_date' => $move->from_date->toDateString(), 'to_date' => $move->to_date->toDateString(), 'note' => $move->note,
                    'employees' => $move->employees()->pluck('employees.id')->all()];
            })
            ->extraModalFooterActions(fn (Action $action) => [
                $action->makeModalSubmitAction('remove', arguments: ['remove' => true])->label('ยกเลิกการย้ายนี้')->color('danger'),
            ])
            ->action(function (array $data, array $arguments) {
                abort_unless($this->canEditHolidays(), 403);
                $old = HolidayMove::findOrFail($arguments['id']);
                $label = self::shortDate($old->from_date).' → '.self::shortDate($old->to_date);
                $old->revert();
                if ($arguments['remove'] ?? false) {
                    $this->refreshCalendar();
                    Notification::make()->title("ยกเลิกการย้ายวันหยุด {$label} แล้ว")->body('ตารางงานของคนกลุ่มนี้กลับไปตามวันทำงานปกติ')->success()->send();

                    return;
                }
                $move = HolidayMove::apply($data['from_date'], $data['to_date'], array_map('intval', $data['employees']), $data['note'] ?? null, auth()->id());
                $this->refreshCalendar();
                Notification::make()->title('บันทึกการย้ายวันหยุด '.count($data['employees']).' คน: '.self::shortDate($move->from_date).' → '.self::shortDate($move->to_date))->success()->send();
            });
    }
}
