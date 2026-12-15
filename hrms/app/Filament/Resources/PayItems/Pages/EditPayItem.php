<?php

namespace App\Filament\Resources\PayItems\Pages;

use App\Filament\Resources\PayItems\PayItemResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPayItem extends EditRecord
{
    protected static string $resource = PayItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
