<?php

namespace App\Filament\Clusters;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** เมนูเดียว "เวลาทำงานรายวัน" — ตารางเวลา + สรุปเวลารายวัน */
class DailyTime extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'ดูข้อมูล: เวลาและการลา';

    protected static ?string $navigationLabel = 'เวลาทำงานรายวัน';

    protected static ?string $clusterBreadcrumb = 'เวลาทำงานรายวัน';

    protected static ?int $navigationSort = 3;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;
}
