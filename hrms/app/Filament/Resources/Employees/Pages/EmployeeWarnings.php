<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\Employees\Pages\Concerns\EmployeeSubPage;
use App\Filament\Resources\Employees\RelationManagers\WarningLettersRelationManager;
use App\Models\WarningLetter;
use App\Services\LateService;
use BackedEnum;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** หน้าย่อย 5/6 — ใบเตือน: สายสะสมของปี + ประวัติใบเตือน (ผู้มีสิทธิ์ warning.view หรือเจ้าตัว) */
class EmployeeWarnings extends ViewRecord
{
    use EmployeeSubPage;

    protected static string $resource = EmployeeResource::class;

    protected static ?string $navigationLabel = 'ใบเตือน';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    public static function canAccess(array $parameters = []): bool
    {
        return parent::canAccess($parameters) && ((auth()->user()?->can('warning.view') ?? false) || static::owns($parameters));
    }

    protected function managers(): array
    {
        return [WarningLettersRelationManager::class];
    }

    /** @return array{year: int, accumulated: int, level: int, thresholds: array<int, int>, issued: int} */
    public function discipline(): array
    {
        $late = app(LateService::class);
        $year = now()->year;
        $summary = $late->yearSummary($late->yearMatrix($year, [$this->record->id])[$this->record->id] ?? []);

        return [
            'year' => $year, 'accumulated' => $summary['accumulated'], 'level' => $summary['level'], 'thresholds' => $late->thresholds(),
            'issued' => WarningLetter::where('employee_id', $this->record->id)->where('year', $year)->where('status', 'issued')->count(),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.resources.employees.warnings')->viewData(['d' => $this->discipline()]),
            $this->getRelationManagersContentComponent(),
        ]);
    }
}
