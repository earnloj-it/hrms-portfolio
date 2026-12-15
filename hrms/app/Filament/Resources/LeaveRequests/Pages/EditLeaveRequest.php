<?php

namespace App\Filament\Resources\LeaveRequests\Pages;

use App\Filament\Pages\PendingWork;
use App\Filament\Resources\LeaveRequests\LeaveRequestResource;
use App\Filament\Resources\LeaveRequests\Pages\Concerns\ValidatesLeave;
use Filament\Resources\Pages\EditRecord;

class EditLeaveRequest extends EditRecord
{
    use ValidatesLeave;

    protected static string $resource = LeaveRequestResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->checkLeave($data, $this->record->id);
    }

    protected function getRedirectUrl(): string
    {
        return PendingWork::getUrl(['kind' => 'leave']);
    }
}
