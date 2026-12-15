<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\Employees\Pages\Concerns\EmployeeSubPage;
use App\Filament\Resources\Employees\Schemas\EmployeeForm;
use BackedEnum;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** หน้าย่อย 2/6 — ตำแหน่งงาน (หน่วยงาน ตำแหน่ง กะ สถานะ วันเริ่มงาน เพดาน OT ประกันสังคม) */
class EmployeeJob extends ViewRecord
{
    use EmployeeSubPage;

    protected static string $resource = EmployeeResource::class;

    protected static ?string $navigationLabel = 'ตำแหน่งงาน';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    public function form(Schema $schema): Schema
    {
        return $schema->components([EmployeeForm::job()]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getFormContentComponent(),
            View::make('filament.resources.employees.department-moves')
                ->viewData(['moves' => $this->record->departmentMoves()->with(['from', 'to', 'author'])->get()]),
        ]);
    }
}
