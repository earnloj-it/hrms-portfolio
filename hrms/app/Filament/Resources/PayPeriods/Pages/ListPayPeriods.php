<?php

namespace App\Filament\Resources\PayPeriods\Pages;

use App\Filament\Resources\PayPeriods\PayPeriodResource;
use App\Models\PayPeriod;
use Filament\Resources\Pages\ListRecords;

class ListPayPeriods extends ListRecords
{
    protected static string $resource = PayPeriodResource::class;

    // งวด = เดือนปฏิทิน สร้างให้อัตโนมัติ (ย้อนหลัง 3 เดือน + เดือนนี้) ไม่ต้องคีย์เอง
    public function mount(): void
    {
        parent::mount();

        for ($i = 3; $i >= 0; $i--) {
            $month = now()->startOfMonth()->subMonths($i);
            PayPeriod::forMonth($month->year, $month->month);
        }
    }
}
