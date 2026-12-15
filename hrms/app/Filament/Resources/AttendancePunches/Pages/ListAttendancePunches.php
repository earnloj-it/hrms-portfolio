<?php

namespace App\Filament\Resources\AttendancePunches\Pages;

use App\Filament\Resources\AttendancePunches\AttendancePunchResource;
use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Device;
use App\Models\Employee;
use App\Support\DataScope;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/**
 * การสแกน (ข้อมูลดิบ) — อ่านอย่างเดียว ดูทีละวัน: หน่วยงานอยู่แถบซ้าย ขวาเป็น "หนึ่งแถวต่อหนึ่งคน"
 * เวลาสแกนทุกครั้งของวันนั้นเรียงในแถวเดียว กดแถวเพื่อดูรายละเอียดแต่ละครั้ง (เครื่อง ช่องทาง GPS รูป)
 * หน้านี้ไม่ตีความ (สาย/ขาด/ลา) — แค่บอกว่ามีสแกนอะไรเข้ามา; การตีความอยู่ที่ ตารางเวลา / สรุปเวลารายวัน
 */
class ListAttendancePunches extends Page
{
    protected static string $resource = AttendancePunchResource::class;

    protected string $view = 'filament.resources.attendance-punches.index';

    public const TABS = ['all' => 'ทุกคนที่สแกน', 'odd' => 'สแกนไม่ครบคู่', 'none' => 'ไม่มีสแกน', 'gps' => 'ลงเวลา GPS', 'flagged' => 'น่าสงสัย'];

    // verify type ของ ZKTeco ที่พบบ่อย
    public const VERIFY = [0 => 'รหัสผ่าน', 1 => 'ลายนิ้วมือ', 2 => 'บัตร', 15 => 'ใบหน้า', 25 => 'ฝ่ามือ'];

    public const SOURCES = ['finger' => 'เครื่องสแกน', 'gps' => 'GPS', 'manual' => 'บันทึกมือ', 'legacyhr' => 'LegacyHR'];

    #[Url]
    public string $date = '';

    /** '' = ทุกหน่วยงาน, 'none' = ยังไม่ระบุหน่วยงาน, 'unlinked' = PIN ที่ยังไม่ผูกพนักงาน, ตัวเลข = id หน่วยงาน */
    #[Url(except: '')]
    public string $department = '';

    #[Url(except: '')]
    public string $q = '';

    #[Url(except: 'all')]
    public string $tab = 'all';

    /** ผลคำนวณของ request นี้ (ไม่ใช่ public จึงไม่ถูกส่งไปกลับกับ Livewire) */
    private array $memo = [];

    public function mount(): void
    {
        if (! $this->validDate($this->date)) {
            $this->date = $this->latestDay();
        }
        $this->normalize();
    }

    public function getTitle(): string
    {
        return 'การสแกน (ข้อมูลดิบ)';
    }

    public function getBreadcrumb(): ?string
    {
        return 'รายวัน';
    }

    public function pick(string $department): void
    {
        $this->department = $department;
        $this->q = '';
        $this->normalize();
    }

    public function updatedDepartment(): void
    {
        $this->q = '';
        $this->normalize();
    }

    public function updatedDate(): void
    {
        if (! $this->validDate($this->date)) {
            $this->date = $this->latestDay();
        }
        $this->normalize();
    }

    public function updatedTab(): void
    {
        $this->normalize();
    }

    public function clearSearch(): void
    {
        $this->q = '';
    }

    private function validDate(string $date): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date) !== false && $date <= now()->toDateString();
    }

    /** วันล่าสุดที่มีสแกนเข้ามา (ปี 2569 ข้อมูลมาจาก LegacyHR ช้ากว่าจริง 1 วัน) — ไม่มีเลย = วันนี้ */
    private function latestDay(): string
    {
        $last = AttendancePunchResource::getEloquentQuery()->where('punched_at', '<=', now()->endOfDay())->max('punched_at');

        return $last ? CarbonImmutable::parse($last)->toDateString() : now()->toDateString();
    }

    private function normalize(): void
    {
        if (! array_key_exists($this->tab, self::TABS)) {
            $this->tab = 'all';
        }
        $known = $this->department === '' || ($this->department === 'none' && $this->groupCount('none')) || ($this->department === 'unlinked' && $this->groupCount('unlinked'))
            || (ctype_digit($this->department) && $this->rail()->flatten(1)->contains('id', (int) $this->department));
        if (! $known) {
            $this->department = '';
        }
    }

    public function searching(): bool
    {
        return trim($this->q) !== '';
    }

    public function day(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->date);
    }

    public function isToday(): bool
    {
        return $this->date === now()->toDateString();
    }

    /** ชื่อเครื่องตาม serial (เครื่องที่ยังไม่ลงทะเบียนแสดง serial ตรง ๆ) */
    public function deviceName(?string $sn): string
    {
        $this->memo['devices'] ??= Device::pluck('name', 'sn');

        return (string) ($this->memo['devices'][$sn] ?? $sn ?? '');
    }

    /** พนักงานในขอบเขตข้อมูลที่ "ควรมีชื่อ" ในวันนั้น: เริ่มงานแล้ว และยังไม่พ้นสภาพ ณ วันนั้น */
    private function roster(): Collection
    {
        $day = $this->date;

        return $this->memo['roster'] ??= Employee::query()->visibleTo(auth()->user())->with('department')
            ->where(fn (Builder $q) => $q->whereNull('start_date')->orWhereDate('start_date', '<=', $day))
            ->where(fn (Builder $q) => $q->where('status', '!=', 'resigned')->orWhereDate('end_date', '>=', $day))
            ->orderBy('employee_code')->get();
    }

    /**
     * ทุกแถวของวันนั้น: คนที่มีสแกน (จัดกลุ่มตาม PIN) + คนที่ต้องสแกนแต่ไม่มีสแกน
     *
     * @return Collection<int, array{key: string, pin: ?string, employee: ?Employee, group: string, punches: Collection<int, AttendancePunch>, gps: bool, flagged: bool, devices: string}>
     */
    public function rows(): Collection
    {
        if (isset($this->memo['rows'])) {
            return $this->memo['rows'];
        }
        $day = $this->day();
        $punches = AttendancePunchResource::getEloquentQuery()->with(['employee.department', 'checkinLocation'])
            ->whereBetween('punched_at', [$day->startOfDay(), $day->endOfDay()])->orderBy('punched_at')->orderBy('id')->get();

        $scanned = $punches->groupBy('pin')->map(function (Collection $list, string|int $pin) {
            // ช่วงคู่ขนาน: สแกนเดียวกันมาทั้งจากเครื่องตรงและจาก LegacyHR (เวลาเป็นนาที) — แสดงครั้งเดียว ใช้ของเครื่องตรง
            $direct = $list->where('source', 'finger')->map(fn (AttendancePunch $p) => $p->punched_at->format('H:i'))->flip();
            $list = $list->reject(fn (AttendancePunch $p) => $p->source === 'legacyhr' && $direct->has($p->punched_at->format('H:i')));
            $employee = $list->first()->employee;

            return [
                'key' => 'pin-'.$pin, 'pin' => (string) $pin, 'employee' => $employee,
                'group' => ! $employee ? 'unlinked' : ($employee->department_id ? (string) $employee->department_id : 'none'),
                'punches' => $list->values(),
                'gps' => $list->contains(fn (AttendancePunch $p) => $p->source === 'gps'),
                'flagged' => $list->contains(fn (AttendancePunch $p) => filled($p->flag_reason)),
                'devices' => $list->pluck('device_sn')->filter()->unique()->map(fn (string $sn) => $this->deviceName($sn))->implode(', '),
            ];
        })->values();

        $seen = $scanned->pluck('employee.id')->filter()->flip();
        $missing = $this->roster()->filter(fn (Employee $e) => ! $seen->has($e->id) && $e->requiresScan())->map(fn (Employee $e) => [
            'key' => 'emp-'.$e->id, 'pin' => $e->scan_pin, 'employee' => $e, 'group' => $e->department_id ? (string) $e->department_id : 'none',
            'punches' => collect(), 'gps' => false, 'flagged' => false, 'devices' => '',
        ])->values();

        // เรียงตามรหัสพนักงาน; PIN ที่ยังไม่ผูกอยู่ท้ายสุด
        return $this->memo['rows'] = $scanned->concat($missing)
            ->sortBy(fn (array $row) => ($row['employee'] ? '0' : '1').($row['employee']?->employee_code ?? str_pad((string) $row['pin'], 12, '0', STR_PAD_LEFT)))->values();
    }

    /** จำนวนคนที่มีสแกน ต่อกลุ่ม (id หน่วยงาน / none / unlinked) */
    public function groupCount(?string $group = null): int|Collection
    {
        $counts = $this->memo['groupCounts'] ??= $this->rows()->filter(fn (array $row) => $row['punches']->isNotEmpty())->countBy('group');

        return $group === null ? $counts : (int) ($counts[$group] ?? 0);
    }

    /** @return Collection<string, Collection<int, Department>> หน่วยงานในแถบซ้าย แยกสำนักงาน/โครงการ */
    public function rail(): Collection
    {
        if (isset($this->memo['rail'])) {
            return $this->memo['rail'];
        }
        $everything = auth()->user()->dataScope() === DataScope::ALL;
        $mine = $this->roster()->pluck('department_id')->filter()->unique()->flip();
        $counts = $this->groupCount();

        return $this->memo['rail'] = Department::orderBy('code')->get()
            ->filter(fn (Department $d) => $counts->has((string) $d->id) || $mine->has($d->id) || ($everything && $d->is_active))
            ->groupBy(fn (Department $d) => $d->type === 'project' ? 'project' : 'office')
            ->sortKeys();
    }

    public function current(): ?Department
    {
        return ctype_digit($this->department) ? $this->rail()->flatten(1)->firstWhere('id', (int) $this->department) : null;
    }

    /** แถวของหน่วยงานที่เลือก (หรือผลค้นหาจากทุกหน่วยงาน) ก่อนกรองแท็บ */
    private function scoped(): Collection
    {
        $rows = $this->rows();
        if ($this->searching()) {
            $terms = preg_split('/\s+/u', mb_strtolower(trim($this->q)), -1, PREG_SPLIT_NO_EMPTY);

            return $rows->filter(function (array $row) use ($terms) {
                $e = $row['employee'];
                $hay = mb_strtolower(implode(' ', [$row['pin'], $e?->employee_code, $e?->full_name, $e?->nickname, $e?->name_en]));

                return collect($terms)->every(fn (string $term) => str_contains($hay, $term));
            })->values();
        }

        return $this->department === '' ? $rows : $rows->where('group', $this->department)->values();
    }

    /** จำนวนของแต่ละแท็บ — GPS / น่าสงสัย ขึ้นเฉพาะเมื่อมี */
    public function tabCounts(): array
    {
        $rows = $this->scoped();
        $with = $rows->filter(fn (array $row) => $row['punches']->isNotEmpty());
        $counts = [
            'all' => $with->count(),
            'odd' => $with->filter(fn (array $row) => $row['punches']->count() % 2 === 1)->count(),
            'none' => $rows->count() - $with->count(),
            'gps' => $with->where('gps', true)->count(),
            'flagged' => $with->where('flagged', true)->count(),
        ];

        return array_filter($counts, fn (int $count, string $key) => $count > 0 || in_array($key, ['all', 'odd', 'none'], true) || $key === $this->tab, ARRAY_FILTER_USE_BOTH);
    }

    /** @return Collection<int, array> แถวที่แสดง */
    public function visibleRows(): Collection
    {
        $rows = $this->scoped();
        if ($this->searching()) {
            return $rows; // ค้นหา = ทุกหน่วยงาน ทั้งคนที่สแกนและไม่มีสแกน
        }

        return (match ($this->tab) {
            'odd' => $rows->filter(fn (array $row) => $row['punches']->count() % 2 === 1),
            'none' => $rows->filter(fn (array $row) => $row['punches']->isEmpty()),
            'gps' => $rows->where('gps', true),
            'flagged' => $rows->where('flagged', true),
            default => $rows->filter(fn (array $row) => $row['punches']->isNotEmpty()),
        })->values();
    }

    /** สรุปของรายการที่เลือก: คนที่สแกน / จำนวนครั้ง / คนที่ไม่มีสแกน */
    public function summary(): array
    {
        $rows = $this->scoped();

        return [
            'people' => $rows->filter(fn (array $row) => $row['punches']->isNotEmpty())->count(),
            'scans' => $rows->sum(fn (array $row) => $row['punches']->count()),
            'missing' => $rows->filter(fn (array $row) => $row['punches']->isEmpty())->count(),
        ];
    }

    public function showsDepartment(): bool
    {
        return $this->searching() || $this->department === '';
    }

    public function canSeeSelfie(): bool
    {
        return auth()->user()->can('checkin.manage');
    }
}
