<?php

namespace App\Filament\Resources\CheckinLocations;

use App\Filament\Clusters\Scanners;
use App\Filament\Resources\CheckinLocations\Pages\CreateCheckinLocation;
use App\Filament\Resources\CheckinLocations\Pages\EditCheckinLocation;
use App\Filament\Resources\CheckinLocations\Pages\ListCheckinLocations;
use App\Filament\Resources\CheckinLocations\Schemas\CheckinLocationForm;
use App\Filament\Resources\CheckinLocations\Tables\CheckinLocationsTable;
use App\Models\CheckinLocation;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class CheckinLocationResource extends Resource
{
    protected static ?string $model = CheckinLocation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static ?string $cluster = Scanners::class;

    protected static ?string $modelLabel = 'จุดลงเวลา GPS';

    protected static ?string $pluralModelLabel = 'จุดลงเวลา GPS';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return CheckinLocationForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CheckinLocationsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCheckinLocations::route('/'),
            'create' => CreateCheckinLocation::route('/create'),
            'edit' => EditCheckinLocation::route('/{record}/edit'),
        ];
    }
}
