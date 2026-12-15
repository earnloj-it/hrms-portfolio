<?php

namespace App\Filament\Resources\PayItems\Pages;

use App\Filament\Resources\PayItems\PayItemResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPayItems extends ListRecords
{
    protected static string $resource = PayItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
