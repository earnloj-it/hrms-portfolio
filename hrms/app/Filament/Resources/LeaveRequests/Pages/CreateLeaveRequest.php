<?php

namespace App\Filament\Resources\LeaveRequests\Pages;

use App\Filament\Pages\PendingWork;
use App\Filament\Resources\LeaveRequests\LeaveRequestResource;
use App\Filament\Resources\LeaveRequests\Pages\Concerns\ValidatesLeave;
use Filament\Resources\Pages\CreateRecord;

class CreateLeaveRequest extends CreateRecord
{
    use ValidatesLeave;

    protected static string $resource = LeaveRequestResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->checkLeave($data) + ['created_by' => auth()->id()];
    }

    protected function getRedirectUrl(): string
    {
        return PendingWork::getUrl(['kind' => 'leave']);
    }
}
