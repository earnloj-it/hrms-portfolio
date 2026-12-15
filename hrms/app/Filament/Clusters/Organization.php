<?php

namespace App\Filament\Clusters;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** เมนูเดียว "โครงสร้างองค์กร" — หน่วยงาน ตำแหน่ง ไซต์งาน */
class Organization extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = 'ตั้งค่า';

    protected static ?string $navigationLabel = 'โครงสร้างองค์กร';

    protected static ?string $clusterBreadcrumb = 'โครงสร้างองค์กร';

    protected static ?int $navigationSort = 1;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;
}
