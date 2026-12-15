<?php

namespace App\Filament\Resources\TimeAdjustments;

use App\Filament\Clusters\Requests;
use App\Filament\Resources\TimeAdjustments\Pages\CreateTimeAdjustment;
use App\Filament\Resources\TimeAdjustments\Pages\EditTimeAdjustment;
use App\Filament\Resources\TimeAdjustments\Pages\ListTimeAdjustments;
use App\Filament\Resources\TimeAdjustments\Schemas\TimeAdjustmentForm;
use App\Filament\Resources\TimeAdjustments\Tables\TimeAdjustmentsTable;
use App\Models\Employee;
use App\Models\TimeAdjustment;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TimeAdjustmentResource extends Resource
{
    protected static ?string $model = TimeAdjustment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    protected static ?string $cluster = Requests::class;

    protected static ?string $modelLabel = 'คำขอปรับเวลา';

    protected static ?string $pluralModelLabel = 'คำขอปรับเวลา';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return TimeAdjustmentForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TimeAdjustmentsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['employee', 'decider', 'deciderEmployee'])
            ->whereIn('employee_id', Employee::withTrashed()->visibleTo(auth()->user())->select('id'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTimeAdjustments::route('/'),
            'create' => CreateTimeAdjustment::route('/create'),
            'edit' => EditTimeAdjustment::route('/{record}/edit'),
        ];
    }
}
