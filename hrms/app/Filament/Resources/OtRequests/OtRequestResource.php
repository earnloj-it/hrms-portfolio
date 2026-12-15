<?php

namespace App\Filament\Resources\OtRequests;

use App\Filament\Clusters\Requests;
use App\Filament\Resources\OtRequests\Pages\CreateOtRequest;
use App\Filament\Resources\OtRequests\Pages\EditOtRequest;
use App\Filament\Resources\OtRequests\Pages\ListOtRequests;
use App\Filament\Resources\OtRequests\Schemas\OtRequestForm;
use App\Filament\Resources\OtRequests\Tables\OtRequestsTable;
use App\Models\Employee;
use App\Models\OtRequest;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class OtRequestResource extends Resource
{
    protected static ?string $model = OtRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBolt;

    protected static ?string $cluster = Requests::class;

    protected static ?string $modelLabel = 'คำขอ OT';

    protected static ?string $pluralModelLabel = 'คำขอ OT';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return OtRequestForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OtRequestsTable::configure($table);
    }

    // เห็นเฉพาะคำขอของพนักงานในขอบเขตข้อมูล (ตัวเอง / ลูกทีม / ทั้งบริษัท)
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['employee', 'decider', 'deciderEmployee'])
            ->whereIn('employee_id', Employee::withTrashed()->visibleTo(auth()->user())->select('id'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOtRequests::route('/'),
            'create' => CreateOtRequest::route('/create'),
            'edit' => EditOtRequest::route('/{record}/edit'),
        ];
    }
}
