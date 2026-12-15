<?php

namespace App\Filament\Pages;

use App\Exports\AttendanceReportExport;
use App\Models\Department;
use App\Models\PayPeriod;
use App\Models\Site;
use App\Services\AttendanceSummary;
use App\Support\HrRules;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Maatwebsite\Excel\Facades\Excel;
use UnitEnum;

/** รายงานสรุปเวลาต่อคนรายงวด + Export Excel ให้บัญชีคิดเงินเดือน */
class AttendanceReport extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'ดูข้อมูล: เวลาและการลา';

    protected static ?string $navigationLabel = 'ตารางลงเวลารายเดือน';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'รายงานสรุปเวลารายงวด';

    protected string $view = 'filament.pages.attendance-report';

    #[Url]
    public string $month = '';

    #[Url]
    public ?string $departmentId = null;

    #[Url]
    public ?string $siteId = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('report.view') ?? false;
    }

    public function mount(): void
    {
        $this->month = $this->firstOfMonth()->format('Y-m');
    }

    /** งวดล่าสุดที่เลือกได้ = งวดของวันนี้ตามรอบตัดยอด (หลังวันตัดยอดเป็นงวดเดือนถัดไป) */
    public function currentMonth(): string
    {
        return vsprintf('%04d-%02d', app(HrRules::class)->cycleOf(CarbonImmutable::today()));
    }

    private function firstOfMonth(): CarbonImmutable
    {
        return rescue(fn () => CarbonImmutable::createFromFormat('!Y-m', $this->month), CarbonImmutable::today()->startOfMonth(), false);
    }

    /** รอบเวลา (สาย/ลา/ขาด) ตามวันตัดยอดของบริษัท @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function range(): array
    {
        $month = $this->firstOfMonth();

        return app(HrRules::class)->cycle($month->year, $month->month);
    }

    /** ช่วงนับ OT = 1 – สิ้นเดือน (จ่ายวันที่ 15 เดือนถัดไป) @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function otRange(): array
    {
        $month = $this->firstOfMonth();

        return [$month, $month->endOfMonth()->startOfDay()];
    }

    public function rangeLabel(): string
    {
        [$from, $to] = $this->range();
        [$otFrom, $otTo] = $this->otRange();

        return 'สาย/ลา/ขาด นับ '.$from->format('d/m').' – '.$to->format('d/m/').($to->year + 543)
            .' · OT นับ '.$otFrom->format('d/m').' – '.$otTo->format('d/m/').($otTo->year + 543);
    }

    public function rows(): Collection
    {
        [$from, $to] = $this->range();
        [$otFrom, $otTo] = $this->otRange();

        return app(AttendanceSummary::class)->rows(auth()->user(), $from, $to, (int) $this->departmentId ?: null, (int) $this->siteId ?: null, $otFrom, $otTo);
    }

    public function period(): ?PayPeriod
    {
        $month = $this->firstOfMonth();

        return PayPeriod::where('year', $month->year)->where('month', $month->month)->first();
    }

    public function departmentOptions(): array
    {
        return Department::orderBy('code')->get()->mapWithKeys(fn ($d) => [$d->id => "{$d->code} {$d->name}"])->all();
    }

    public function siteOptions(): array
    {
        return Site::orderBy('code')->pluck('name', 'id')->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Export Excel')->icon('heroicon-o-arrow-down-tray')
                ->visible(fn () => auth()->user()->can('report.export'))
                ->action(function () {
                    abort_unless(auth()->user()->can('report.export'), 403);
                    [$from, $to] = $this->range();
                    [$otFrom, $otTo] = $this->otRange();

                    activity()->causedBy(auth()->user())->withProperties(['month' => $this->month, 'department' => $this->departmentId, 'site' => $this->siteId])
                        ->log('export รายงานสรุปเวลา');

                    return Excel::download(
                        new AttendanceReportExport(auth()->user(), $from, $to, (int) $this->departmentId ?: null, (int) $this->siteId ?: null, $otFrom, $otTo),
                        "attendance-{$this->month}.xlsx"
                    );
                }),
        ];
    }
}
