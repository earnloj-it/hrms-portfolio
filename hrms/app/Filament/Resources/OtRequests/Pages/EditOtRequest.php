<?php

namespace App\Filament\Resources\OtRequests\Pages;

use App\Filament\Pages\PendingWork;
use App\Filament\Resources\OtRequests\OtRequestResource;
use App\Filament\Resources\OtRequests\Pages\Concerns\PreparesOt;
use Filament\Resources\Pages\EditRecord;

class EditOtRequest extends EditRecord
{
    use PreparesOt;

    protected static string $resource = OtRequestResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->checkOt($data, $this->record->id);
    }

    protected function getRedirectUrl(): string
    {
        return PendingWork::getUrl(['kind' => 'ot']);
    }
}
