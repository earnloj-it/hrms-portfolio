<?php

namespace App\Filament\Resources\EmployeeForms\Pages;

use App\Filament\Resources\EmployeeForms\EmployeeFormResource;
use Filament\Resources\Pages\ListRecords;

class ListEmployeeForms extends ListRecords
{
    protected static string $resource = EmployeeFormResource::class;
}
