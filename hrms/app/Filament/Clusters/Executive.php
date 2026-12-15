<?php

namespace App\Filament\Clusters;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** เมนูเดียว "ฝ่ายบริหาร" — ภาพรวม / เทียบหน่วยงาน / คนที่ต้องดูแล (แบบหน้าจอ ธ.ค. 2569 หน้า 15–17) อ่านอย่างเดียว */
class Executive extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static string|UnitEnum|null $navigationGroup = 'ฝ่ายบริหาร';

    protected static ?string $navigationLabel = 'แดชบอร์ดผู้บริหาร';

    protected static ?string $clusterBreadcrumb = 'ฝ่ายบริหาร';

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;
}
