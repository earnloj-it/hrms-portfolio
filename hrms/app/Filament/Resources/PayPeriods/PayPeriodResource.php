<?php

namespace App\Filament\Resources\PayPeriods;

use App\Filament\Resources\PayPeriods\Pages\ListPayPeriods;
use App\Filament\Resources\PayPeriods\Tables\PayPeriodsTable;
use App\Models\PayPeriod;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class PayPeriodResource extends Resource
{
    protected static ?string $model = PayPeriod::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLockClosed;

    protected static string|UnitEnum|null $navigationGroup = 'งานประจำวัน';

    protected static ?string $navigationLabel = 'ปิดงวด';

    protected static ?string $modelLabel = 'งวดเวลา';

    protected static ?string $pluralModelLabel = 'งวดเวลา (ล็อกงวด)';

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return PayPeriodsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPayPeriods::route('/'),
        ];
    }
}
