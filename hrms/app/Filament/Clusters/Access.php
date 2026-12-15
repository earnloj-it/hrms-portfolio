<?php

namespace App\Filament\Clusters;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** เมนูเดียว "ผู้ใช้และสิทธิ์" — ผู้ใช้ + บทบาท (IT) */
class Access extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string|UnitEnum|null $navigationGroup = 'ตั้งค่า';

    protected static ?string $navigationLabel = 'ผู้ใช้และสิทธิ์';

    protected static ?string $clusterBreadcrumb = 'ผู้ใช้และสิทธิ์';

    protected static ?int $navigationSort = 6;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;
}
