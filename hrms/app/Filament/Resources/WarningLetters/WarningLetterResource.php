<?php

namespace App\Filament\Resources\WarningLetters;

use App\Filament\Resources\WarningLetters\Pages\CreateWarningLetter;
use App\Filament\Resources\WarningLetters\Pages\EditWarningLetter;
use App\Filament\Resources\WarningLetters\Pages\ListWarningLetters;
use App\Filament\Resources\WarningLetters\Schemas\WarningLetterForm;
use App\Filament\Resources\WarningLetters\Tables\WarningLettersTable;
use App\Models\WarningLetter;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class WarningLetterResource extends Resource
{
    protected static ?string $model = WarningLetter::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static string|UnitEnum|null $navigationGroup = 'แก้ไขข้อมูล';

    protected static ?string $navigationLabel = 'ใบเตือนและวินัย';

    protected static ?string $modelLabel = 'ใบเตือน';

    protected static ?string $pluralModelLabel = 'ใบเตือน';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return WarningLetterForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return WarningLettersTable::configure($table);
    }

    /** เห็นเฉพาะใบเตือนของพนักงานในขอบเขตข้อมูลของผู้ใช้ */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereHas('employee', fn (Builder $query) => $query->withTrashed()->visibleTo(auth()->user()));
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = static::getEloquentQuery()->where('status', 'pending')->count();

        return $pending ? (string) $pending : null;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWarningLetters::route('/'),
            'create' => CreateWarningLetter::route('/create'),
            'edit' => EditWarningLetter::route('/{record}/edit'),
        ];
    }
}
