<?php

namespace App\Filament\Clusters;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** เมนูเดียว "เครื่องสแกนและจุดลงเวลา" — เครื่องสแกน จุดลงเวลา GPS อุปกรณ์ลงเวลา (IT) */
class Scanners extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFingerPrint;

    protected static string|UnitEnum|null $navigationGroup = 'ตั้งค่า';

    protected static ?string $navigationLabel = 'เครื่องสแกนและจุดลงเวลา';

    protected static ?string $clusterBreadcrumb = 'เครื่องสแกนและจุดลงเวลา';

    protected static ?int $navigationSort = 5;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;
}
