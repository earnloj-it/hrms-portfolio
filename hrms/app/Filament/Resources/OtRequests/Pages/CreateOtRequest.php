<?php

namespace App\Filament\Resources\OtRequests\Pages;

use App\Filament\Pages\PendingWork;
use App\Filament\Resources\OtRequests\OtRequestResource;
use App\Filament\Resources\OtRequests\Pages\Concerns\PreparesOt;
use Filament\Resources\Pages\CreateRecord;

class CreateOtRequest extends CreateRecord
{
    use PreparesOt;

    protected static string $resource = OtRequestResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->checkOt($data) + ['created_by' => auth()->id()];
    }

    protected function getRedirectUrl(): string
    {
        return PendingWork::getUrl(['kind' => 'ot']);
    }
}
