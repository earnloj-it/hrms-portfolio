<?php

namespace App\Filament\Resources\Shifts\Tables;

use App\Models\Shift;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ShiftsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->label('รหัส')->searchable(),
                TextColumn::make('name')->label('ชื่อกะ')->searchable(),
                TextColumn::make('start_time')->label('เวลาทำงาน')
                    ->formatStateUsing(fn (Shift $record) => substr($record->start_time, 0, 5).' – '.substr($record->end_time, 0, 5))
                    ->description(fn (Shift $record) => $record->break_start
                        ? 'พัก '.substr($record->break_start, 0, 5).' – '.substr((string) $record->break_end, 0, 5) : null),
                TextColumn::make('work_days')->label('วันทำงาน')->badge()
                    ->formatStateUsing(fn ($state) => Shift::WEEKDAYS[(int) $state] ?? $state),
                TextColumn::make('late_grace_minutes')->label('อนุโลมสาย')->suffix(' นาที'),
                TextColumn::make('employees_count')->label('พนักงาน')->counts('employees'),
                IconColumn::make('is_default')->label('กะเริ่มต้น')->boolean(),
                IconColumn::make('is_active')->label('ใช้งาน')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
