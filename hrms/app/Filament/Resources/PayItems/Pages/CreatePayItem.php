<?php

namespace App\Filament\Resources\PayItems\Pages;

use App\Filament\Resources\PayItems\PayItemResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePayItem extends CreateRecord
{
    protected static string $resource = PayItemResource::class;
}
