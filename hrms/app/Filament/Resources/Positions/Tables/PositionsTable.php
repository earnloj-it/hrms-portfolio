<?php

namespace App\Filament\Resources\Positions\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PositionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('level', 'desc')
            ->columns([
                TextColumn::make('name')->label('ตำแหน่ง')->searchable()->sortable(),
                TextColumn::make('level')->label('ระดับ')->sortable(),
                TextColumn::make('employees_count')->label('พนักงาน')->counts('employees')->sortable(),
                IconColumn::make('is_active')->label('ใช้งาน')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
