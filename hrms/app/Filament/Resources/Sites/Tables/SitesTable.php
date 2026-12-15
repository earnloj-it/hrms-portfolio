<?php

namespace App\Filament\Resources\Sites\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SitesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->label('รหัส')->searchable()->sortable(),
                TextColumn::make('name')->label('ชื่อ')->searchable()->sortable(),
                TextColumn::make('type')->label('ประเภท')->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'office' ? 'สำนักงาน' : 'ไซต์งาน'),
                TextColumn::make('employees_count')->label('พนักงาน')->counts('employees')->sortable(),
                IconColumn::make('is_active')->label('ใช้งาน')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
