<?php

namespace App\Filament\Resources\Employees\RelationManagers;

use App\Models\WarningLetter;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * ประวัติใบเตือนของพนักงาน (อ่านอย่างเดียว — บันทึก/ออกใบเตือนทำที่เมนู วินัย / โบนัส › ใบเตือน)
 * ผู้มีสิทธิ์ warning.view เห็นทุกสถานะ; เจ้าตัวเห็นเฉพาะใบที่ออกแล้ว
 */
class WarningLettersRelationManager extends RelationManager
{
    protected static string $relationship = 'warningLetters';

    protected static ?string $title = 'ประวัติใบเตือน';

    protected static ?string $modelLabel = 'ใบเตือน';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $user->can('warning.view') || $user->employee_id === $ownerRecord->getKey();
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => auth()->user()->can('warning.view') ? $query : $query->where('status', 'issued'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('year')->label('ปี')->formatStateUsing(fn ($state) => $state + 543),
                TextColumn::make('category')->label('เรื่อง')
                    ->formatStateUsing(fn (WarningLetter $record) => $record->title)
                    ->description(fn (WarningLetter $record) => $record->late_minutes ? "สายสะสม {$record->late_minutes} นาที" : null),
                TextColumn::make('kind')->label('ประเภท')->formatStateUsing(fn (string $state) => WarningLetter::KINDS[$state] ?? $state),
                TextColumn::make('issued_date')->label('วันที่ออก')->date('d/m/Y')->placeholder('—'),
                TextColumn::make('status')->label('สถานะ')->badge()
                    ->formatStateUsing(fn (string $state) => WarningLetter::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => ['pending' => 'warning', 'issued' => 'danger', 'cancelled' => 'gray'][$state] ?? 'gray'),
                TextColumn::make('detail')->label('รายละเอียด')->limit(60)->placeholder('—'),
            ]);
    }
}
