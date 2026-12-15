<?php

namespace App\Filament\Resources\OtRequests\Pages;

use App\Filament\Resources\OtRequests\OtRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListOtRequests extends ListRecords
{
    protected static string $resource = OtRequestResource::class;

    // ทะเบียนอ่านอย่างเดียว — คีย์/อนุมัติ/แก้ไข ทำที่หน้างานค้าง (PendingWork)
}
