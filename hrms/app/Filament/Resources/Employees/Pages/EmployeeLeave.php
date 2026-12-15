<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\Employees\Pages\Concerns\EmployeeSubPage;
use App\Filament\Resources\Employees\RelationManagers\LeaveRequestsRelationManager;
use App\Filament\Resources\Employees\Widgets\EmployeeLeaveStats;
use BackedEnum;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** หน้าย่อย 3/6 — การลา: สถิติการลาของปี + ประวัติการลา */
class EmployeeLeave extends ViewRecord
{
    use EmployeeSubPage;

    protected static string $resource = EmployeeResource::class;

    protected static ?string $navigationLabel = 'การลา';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDateRange;

    public static function canAccess(array $parameters = []): bool
    {
        return parent::canAccess($parameters) && (auth()->user()?->can('leave.view') ?? false);
    }

    protected function managers(): array
    {
        return [LeaveRequestsRelationManager::class];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([$this->getRelationManagersContentComponent()]);
    }

    protected function getHeaderWidgets(): array
    {
        return [EmployeeLeaveStats::class];
    }
}
