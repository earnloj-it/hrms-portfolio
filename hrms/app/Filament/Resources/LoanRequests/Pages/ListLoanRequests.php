<?php

namespace App\Filament\Resources\LoanRequests\Pages;

use App\Filament\Resources\LoanRequests\LoanRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListLoanRequests extends ListRecords
{
    protected static string $resource = LoanRequestResource::class;
}
