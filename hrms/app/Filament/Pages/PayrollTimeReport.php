<?php

namespace App\Filament\Pages;

use App\Models\AttendanceCycleSummary;
use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Services\LateService;
use App\Services\OtPayService;
use App\Support\HrRules;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/**
 * ตัวเลขเงินที่มาจากเวลา สำหรับฝ่ายบัญชี: ค่า OT หลังเพดาน "โอทีอั้น" + ยอดหักสายเกินอนุโลม
 * เห็นเฉพาะผู้มีสิทธิ์ salary.view (ยอดหัก/ยอด OT คำนวณย้อนกลับเป็นเงินเดือนได้)
 */
class PayrollTimeReport extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    // ระบบไม่ทำเงินเดือน (แบบหน้าจอ ธ.ค. 2569): ซ่อนจากเมนู เก็บหน้าและข้อมูลไว้ — เปิดด้วย URL ได้เฉพาะผู้มีสิทธิ์เดิม
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'ค่า OT / หักสาย';

    protected static ?string $title = 'ค่า OT และหักสายรายเดือน';

    protected string $view = 'filament.pages.payroll-time-report';

    #[Url]
    public string $month = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('salary.view') ?? false;
    }

    public function mount(): void
    {
        $this->month = $this->firstOfMonth()->format('Y-m');
    }

    private function firstOfMonth(): CarbonImmutable
    {
        return rescue(fn () => CarbonImmutable::createFromFormat('!Y-m', $this->month), CarbonImmutable::today()->startOfMonth(), false);
    }

    public function otRows(): Collection
    {
        $month = $this->firstOfMonth();

        return app(OtPayService::class)->rows(auth()->user(), $month->year, $month->month);
    }

    /** คนที่สายเกินอนุโลมในรอบของเดือนนั้น */
    public function lateRows(): Collection
    {
        $month = $this->firstOfMonth();
        [$from, $to] = app(HrRules::class)->cycle($month->year, $month->month);
        $late = app(LateService::class);

        $ids = AttendanceDay::where('late_minutes', '>', 0)->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)
            ->distinct()->pluck('employee_id')
            // + คนที่มียอดสายยกมาจากระบบเดิมของรอบนี้
            ->merge(AttendanceCycleSummary::where('year', $month->year)->where('month', $month->month)->where('late_minutes', '>', 0)->pluck('employee_id'))
            ->unique();

        return Employee::withTrashed()->visibleTo(auth()->user())->with('department')->whereIn('id', $ids)->get()
            ->map(fn (Employee $employee) => [
                'employee_code' => $employee->employee_code,
                'name' => $employee->full_name,
                'department' => $employee->department?->name,
                'monthly' => $employee->employment_type === 'monthly',
            ] + $late->deduction($employee, $month->year, $month->month))
            ->filter(fn (array $row) => $row['minutes'] > 0)
            ->sortBy([['department', 'asc'], ['employee_code', 'asc']])->values();
    }

    public function cycleLabel(): string
    {
        $month = $this->firstOfMonth();
        [$from, $to] = app(HrRules::class)->cycle($month->year, $month->month);

        return $from->format('d/m').' – '.$to->format('d/m/').($to->year + 543);
    }
}
