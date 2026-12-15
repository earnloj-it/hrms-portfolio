<?php

namespace App\Filament\Resources\CheckinLocations\Pages;

use App\Filament\Resources\CheckinLocations\CheckinLocationResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCheckinLocation extends EditRecord
{
    protected static string $resource = CheckinLocationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
