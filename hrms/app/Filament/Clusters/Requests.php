<?php

namespace App\Filament\Clusters;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** เมนูเดียว "คำขอ OT-ใบลา" — ทะเบียนใบลา / OT / ปรับเวลา (อ่านอย่างเดียว — อนุมัติที่หน้างานค้าง) */
class Requests extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'ดูข้อมูล: เวลาและการลา';

    protected static ?string $navigationLabel = 'คำขอ OT-ใบลา';

    protected static ?string $clusterBreadcrumb = 'คำขอ OT-ใบลา';

    protected static ?int $navigationSort = 4;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;
}
