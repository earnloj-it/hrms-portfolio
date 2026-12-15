<?php

namespace App\Filament\Resources\TimeAdjustments\Pages;

use App\Filament\Pages\PendingWork;
use App\Filament\Resources\TimeAdjustments\Pages\Concerns\ChecksAdjustment;
use App\Filament\Resources\TimeAdjustments\TimeAdjustmentResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTimeAdjustment extends CreateRecord
{
    use ChecksAdjustment;

    protected static string $resource = TimeAdjustmentResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->checkAdjustment($data) + ['created_by' => auth()->id()];
    }

    protected function getRedirectUrl(): string
    {
        return PendingWork::getUrl(['kind' => 'adjust']);
    }
}
