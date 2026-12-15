<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Filament\Resources\Departments\DepartmentResource;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Models\Department;
use App\Models\Employee;
use App\Support\DataScope;
use App\Support\HrRules;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/**
 * หน้าพนักงาน: หน่วยงานอยู่แถบซ้าย รายชื่อของหน่วยงานที่เลือกอยู่ขวา (ไม่มีตารางกว้างที่ต้องเลื่อนข้าง)
 * ช่องค้นหาเห็นตลอดและค้นทั้งบริษัททุกสถานะ · "ย้ายคนเข้า" ย้ายหลายคนพร้อมกันและเก็บประวัติ (DepartmentMove)
 */
class ListEmployees extends Page
{
    protected static string $resource = EmployeeResource::class;

    protected string $view = 'filament.resources.employees.index';

    public const STATUS_TABS = ['working' => 'ทำงานอยู่', 'probation' => 'ทดลองงาน', 'resigned' => 'พ้นสภาพ', 'all' => 'ทั้งหมด', 'deleted' => 'ลบแล้ว'];

    /** '' = ทุกหน่วยงาน, 'none' = ยังไม่ระบุหน่วยงาน, ตัวเลข = id หน่วยงาน */
    #[Url(except: '')]
    public string $department = '';

    #[Url(except: '')]
    public string $q = '';

    #[Url(except: 'working')]
    public string $status = 'working';

    /** โหมดแก้ไข (เมนู "ข้อมูลพนักงาน (แก้ไข)") — ดู EditMode; โหมดดูไม่มีปุ่มเพิ่ม/ย้าย/แก้ */
    #[Url(except: false)]
    public bool $edit = false;

    /** ผลนับของ request นี้ — ล้างเมื่อย้ายคน (ไม่ใช่ public จึงไม่ถูกส่งไปกลับกับ Livewire) */
    private array $memo = [];

    public function mount(): void
    {
        $this->normalize();
    }

    public function getTitle(): string
    {
        return $this->edit ? 'ข้อมูลพนักงาน (แก้ไข)' : 'พนักงาน';
    }

    public function getBreadcrumb(): ?string
    {
        return 'รายการ';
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

    public function updatedStatus(): void
    {
        $this->normalize();
    }

    public function clearSearch(): void
    {
        $this->q = '';
    }

    /** ค่าจาก URL ที่ไม่มีอยู่จริง (หน่วยงานถูกลบ / นอกขอบเขตข้อมูล) = กลับไปค่าเริ่มต้น */
    private function normalize(): void
    {
        if (! array_key_exists($this->status, self::STATUS_TABS) || ($this->status === 'deleted' && ! $this->canSeeDeleted())) {
            $this->status = 'working';
        }
        if ($this->department !== '' && $this->department !== 'none' && ! $this->rail()->flatten(1)->contains('id', (int) $this->department)) {
            $this->department = '';
        }
    }

    public function searching(): bool
    {
        return trim($this->q) !== '';
    }

    public function canSeeDeleted(): bool
    {
        return auth()->user()->can('employee.delete');
    }

    private function base(): Builder
    {
        return EmployeeResource::getEloquentQuery();
    }

    /** จำนวนคนที่ยังทำงานอยู่ ต่อหน่วยงาน (key '' = ยังไม่ระบุหน่วยงาน) */
    public function headcounts(): Collection
    {
        return $this->memo['headcounts'] ??= $this->base()->where('status', '!=', 'resigned')->toBase()
            ->selectRaw('department_id, count(*) as people')->groupBy('department_id')->get()
            ->mapWithKeys(fn ($row) => [(string) $row->department_id => (int) $row->people]);
    }

    /**
     * หน่วยงานในแถบซ้าย แยกสำนักงาน/โครงการ — ผู้ใช้ที่เห็นทั้งบริษัทเห็นทุกหน่วยงานที่เปิดอยู่ (รวมโครงการใหม่ที่ยังไม่มีคน)
     * ผู้ใช้ที่ขอบเขตจำกัดเห็นเฉพาะหน่วยงานที่มีคนในขอบเขตของตัวเอง
     *
     * @return Collection<string, Collection<int, Department>>
     */
    public function rail(): Collection
    {
        $counts = $this->headcounts();
        $everything = auth()->user()->dataScope() === DataScope::ALL;

        return $this->memo['rail'] ??= Department::orderBy('code')->get()
            ->filter(fn (Department $d) => $counts->has((string) $d->id) || ($everything && $d->is_active))
            ->groupBy(fn (Department $d) => $d->type === 'project' ? 'project' : 'office')
            ->sortKeys();
    }

    public function current(): ?Department
    {
        return ctype_digit($this->department) ? $this->rail()->flatten(1)->firstWhere('id', (int) $this->department) : null;
    }

    private function inDepartment(Builder $query): Builder
    {
        return match (true) {
            $this->department === '' => $query,
            $this->department === 'none' => $query->whereNull('department_id'),
            default => $query->where('department_id', (int) $this->department),
        };
    }

    /** จำนวนคนของแต่ละแท็บสถานะ ในหน่วยงานที่เลือก */
    public function statusCounts(): array
    {
        $by = $this->inDepartment($this->base())->toBase()->selectRaw('status, count(*) as people')->groupBy('status')->pluck('people', 'status');
        $counts = [
            'working' => (int) $by->except('resigned')->sum(),
            'probation' => (int) ($by['probation'] ?? 0),
            'resigned' => (int) ($by['resigned'] ?? 0),
            'all' => (int) $by->sum(),
        ];
        if ($this->canSeeDeleted()) {
            $deleted = $this->inDepartment($this->base()->onlyTrashed())->count();
            if ($deleted || $this->status === 'deleted') {
                $counts['deleted'] = $deleted;
            }
        }

        return $counts;
    }

    /** @return Collection<int, Employee> */
    public function people(): Collection
    {
        $query = $this->base()->with(['department', 'position']);

        if ($this->searching()) {
            // ค้นหา = ทั้งบริษัท ทุกสถานะ; หลายคำ = ต้องเจอทุกคำ (เช่น "สมชาย ใจดี")
            foreach (preg_split('/\s+/u', trim($this->q), -1, PREG_SPLIT_NO_EMPTY) as $term) {
                $like = "%{$term}%";
                $query->where(fn (Builder $q) => $q
                    ->where('employee_code', 'like', $like)->orWhere('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                    ->orWhere('nickname', 'like', $like)->orWhere('name_en', 'like', $like)
                    ->orWhereHas('position', fn (Builder $p) => $p->where('name', 'like', $like)));
            }
        } else {
            $this->inDepartment($query);
            match ($this->status) {
                'working' => $query->where('status', '!=', 'resigned'),
                'probation', 'resigned' => $query->where('status', $this->status),
                'deleted' => $query->onlyTrashed(),
                default => null,
            };
        }

        return $query->orderBy('employee_code')->get();
    }

    /** แสดงคอลัมน์หน่วยงานเมื่อรายชื่อมาจากหลายหน่วยงาน */
    public function showsDepartment(): bool
    {
        return $this->searching() || $this->department === '';
    }

    public static function date(?CarbonInterface $date): string
    {
        return $date ? $date->format('d/m/').($date->year + 543) : '';
    }

    public static function tenure(Employee $employee): string
    {
        if (! $employee->start_date) {
            return '';
        }
        $until = $employee->status === 'resigned' && $employee->end_date ? $employee->end_date : now();
        $years = (int) $employee->start_date->diffInYears($until);

        return $employee->start_date->gt($until) ? '' : ($years < 1 ? 'ปีแรก' : "{$years} ปี");
    }

    public function canMove(): bool
    {
        return $this->edit && auth()->user()->can('employee.update');
    }

    public function departmentEditUrl(): ?string
    {
        $department = $this->current();

        return $this->edit && $department && auth()->user()->can('update', $department) ? DepartmentResource::getUrl('edit', ['record' => $department]) : null;
    }

    public function departmentCreateUrl(): ?string
    {
        return $this->edit && auth()->user()->can('create', Department::class) ? DepartmentResource::getUrl('create') : null;
    }

    /** คนที่ย้ายเข้าหน่วยงานที่เลือกได้: ยังทำงานอยู่ อยู่หน่วยงานอื่น และอยู่ในขอบเขตข้อมูลของผู้ใช้ */
    private function movable(): array
    {
        $target = (int) $this->department;

        return $this->base()->with('department')->where('status', '!=', 'resigned')
            ->where(fn (Builder $q) => $q->whereNull('department_id')->orWhere('department_id', '!=', $target))
            ->orderBy('employee_code')->get()
            ->mapWithKeys(fn (Employee $e) => [$e->id => trim("{$e->employee_code} {$e->full_name}".($e->nickname ? " ({$e->nickname})" : '')).' — '.($e->department?->short_name ?? 'ยังไม่ระบุหน่วยงาน')])
            ->all();
    }

    public function moveInAction(): Action
    {
        return Action::make('moveIn')->label('ย้ายคนเข้า')->color('gray')
            ->visible(fn () => $this->current() !== null && $this->canMove())
            ->modalHeading(fn () => 'ย้ายคนเข้า '.$this->current()?->short_name)
            ->modalDescription(fn () => HrRules::value('legacyhr_sync')
                ? 'ระบบจะเก็บประวัติการย้ายไว้ให้ · ปีนี้ LegacyHR ยังเป็นระบบหลัก — ต้องย้ายหน่วยงานใน LegacyHR ด้วย ไม่เช่นนั้นการดึงข้อมูลเช้าวันถัดไปจะย้ายกลับตาม LegacyHR'
                : 'ระบบจะเก็บประวัติการย้ายไว้ให้ ดูย้อนหลังได้ที่แท็บ "ตำแหน่งงาน" ของแต่ละคน')
            ->modalSubmitActionLabel('ย้าย')
            ->modalWidth('lg')
            ->schema([
                Select::make('employees')->label('พนักงานที่จะย้ายเข้า')->multiple()->searchable()->required()
                    ->options(fn () => $this->movable())
                    ->helperText('พิมพ์ชื่อ ชื่อเล่น หรือรหัส เลือกได้หลายคน'),
                DatePicker::make('effective_date')->label('มีผลตั้งแต่วันที่')->native(false)->displayFormat('d/m/Y')
                    ->default(fn () => now()->toDateString())->maxDate(fn () => now()->endOfDay())->required(),
                TextInput::make('note')->label('หมายเหตุ')->maxLength(200)->placeholder('เช่น ย้ายตามโครงการใหม่'),
            ])
            ->action(function (array $data) {
                $department = $this->current();
                abort_unless($department && $this->canMove(), 403);

                $moved = 0;
                foreach ($this->base()->with('department')->whereKey($data['employees'])->get() as $employee) {
                    abort_unless(auth()->user()->can('update', $employee), 403);
                    $moved += (int) $employee->moveTo($department, ['effective_date' => $data['effective_date'], 'note' => $data['note'] ?? null]);
                }

                $this->memo = [];
                Notification::make()->title("ย้าย {$moved} คนเข้า {$department->short_name} แล้ว")->success()->send();
            });
    }

    /** โหมดดู → หน้าข้อมูล (อ่านอย่างเดียว), โหมดแก้ไข → หน้าแก้ไข (ถ้าแก้คนนี้ได้) */
    public function personUrl(Employee $person): string
    {
        return EmployeeResource::getUrl($this->edit && auth()->user()->can('update', $person) ? 'edit' : 'view', ['record' => $person]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('editMode')->label('แก้ไขข้อมูลพนักงาน')->icon('heroicon-o-pencil-square')
                ->url(fn () => EmployeeResource::getUrl('index', array_filter(['edit' => 1, 'department' => $this->department, 'status' => $this->status === 'working' ? null : $this->status, 'q' => $this->q])))
                ->visible(fn () => ! $this->edit && (auth()->user()->can('employee.update') || auth()->user()->can('employee.create'))),
            Action::make('create')->label('เพิ่มพนักงาน')
                ->url(fn () => EmployeeResource::getUrl('create'))
                ->visible(fn () => $this->edit && EmployeeResource::canCreate()),
        ];
    }
}
