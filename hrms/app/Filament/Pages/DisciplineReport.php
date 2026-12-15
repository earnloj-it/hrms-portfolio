<?php

namespace App\Filament\Pages;

use App\Models\Employee;
use App\Models\WarningLetter;
use App\Services\BonusService;
use App\Services\LateService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use UnitEnum;

/** สายสะสมรายรอบ + สรุปหักโบนัสประจำปี (HR.008 / HR.009-2569) — ไม่มีตัวเลขเงิน */
class DisciplineReport extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'ดูข้อมูล: พนักงาน';

    protected static ?string $navigationLabel = 'สายสะสม / หักโบนัส';

    protected static ?string $title = 'สายสะสมและสรุปหักโบนัส';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.discipline-report';

    #[Url]
    public string $year = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('bonus.view') ?? false;
    }

    public function mount(): void
    {
        $this->year = $this->year ?: (string) now()->year;
    }

    /** คนที่มีเวลาสายในปีนั้น: นาทีสายรายรอบ + ส่วนเกินสะสม + ระดับ */
    public function lateRows(): Collection
    {
        $late = app(LateService::class);
        $matrix = $late->yearMatrix((int) $this->year);
        $letters = WarningLetter::where('year', (int) $this->year)->where('category', 'late')->where('status', '!=', 'cancelled')
            ->get()->groupBy('employee_id');

        return Employee::withTrashed()->visibleTo(auth()->user())->with('department')->whereIn('id', array_keys($matrix))->get()
            ->map(fn (Employee $employee) => [
                'employee_code' => $employee->employee_code,
                'name' => $employee->full_name,
                'department' => $employee->department?->name,
                'letters' => $letters->get($employee->id, collect())->max('sequence') ?? 0,
            ] + $late->yearSummary($matrix[$employee->id]))
            ->sortByDesc('accumulated')->values();
    }

    public function bonusRows(): Collection
    {
        return app(BonusService::class)->rows(auth()->user(), (int) $this->year);
    }

    public function thresholds(): array
    {
        return app(LateService::class)->thresholds();
    }
}
