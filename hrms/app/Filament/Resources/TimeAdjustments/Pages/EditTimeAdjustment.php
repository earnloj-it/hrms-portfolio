<?php

namespace App\Filament\Resources\TimeAdjustments\Pages;

use App\Filament\Pages\PendingWork;
use App\Filament\Resources\TimeAdjustments\Pages\Concerns\ChecksAdjustment;
use App\Filament\Resources\TimeAdjustments\TimeAdjustmentResource;
use Filament\Resources\Pages\EditRecord;

class EditTimeAdjustment extends EditRecord
{
    use ChecksAdjustment;

    protected static string $resource = TimeAdjustmentResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->checkAdjustment($data);
    }

    protected function getRedirectUrl(): string
    {
        return PendingWork::getUrl(['kind' => 'adjust']);
    }
}
