<?php

namespace App\Filament\Resources\TimeAdjustments\Pages;

use App\Filament\Resources\TimeAdjustments\TimeAdjustmentResource;
use Filament\Resources\Pages\ListRecords;

class ListTimeAdjustments extends ListRecords
{
    protected static string $resource = TimeAdjustmentResource::class;

    // ทะเบียนอ่านอย่างเดียว — คีย์/อนุมัติ/แก้ไข ทำที่หน้างานค้าง (PendingWork)
}
