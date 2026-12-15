<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Filament\Pages\AttendanceTimeline;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\Employees\Pages\Concerns\EmployeeSubPage;
use App\Models\PayPeriod;
use App\Services\ScanSheet;
use App\Support\HrRules;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

/** หน้าย่อย 4/6 — เวลาทำงาน: ตารางเวลาทุกวันของรอบตัดยอด (ข้อมูลชุดเดียวกับเมนู ตารางเวลา) */
class EmployeeTime extends ViewRecord
{
    use EmployeeSubPage;

    protected static string $resource = EmployeeResource::class;

    protected static ?string $navigationLabel = 'เวลาทำงาน';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    /** งวดเดือน Y-m (รอบตัดยอด) */
    #[Url]
    public string $period = '';

    public static function canAccess(array $parameters = []): bool
    {
        return parent::canAccess($parameters) && ((auth()->user()?->can('attendance.view') ?? false) || static::owns($parameters));
    }

    public function currentPeriod(): string
    {
        return vsprintf('%04d-%02d', app(HrRules::class)->cycleOf(CarbonImmutable::today()));
    }

    public function periodStart(): CarbonImmutable
    {
        $current = CarbonImmutable::createFromFormat('!Y-m', $this->currentPeriod());
        $parsed = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m', $this->period), null, false);

        return ($parsed ?: $current)->min($current);
    }

    public function content(Schema $schema): Schema
    {
        $start = $this->periodStart();
        $this->period = $start->format('Y-m');
        [$from, $to] = app(HrRules::class)->cycle($start->year, $start->month);

        return $schema->components([
            View::make('filament.resources.employees.time')->viewData([
                'page' => $this,
                'row' => app(ScanSheet::class)->cycle(auth()->user(), $start->year, $start->month, null, $this->record->id)->first(),
                'cycle' => [$from, $to],
                'otLabel' => PayPeriod::THAI_MONTHS[$start->month],
                'dayUrl' => AttendanceTimeline::canAccess() ? fn (string $date) => AttendanceTimeline::getUrl(['date' => $date]) : null,
            ]),
        ]);
    }
}
