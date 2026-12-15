<?php

namespace App\Filament\Resources\Roles\Tables;

use App\Support\DataScope;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RolesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('label')->label('บทบาท')->searchable(),
                TextColumn::make('name')->label('รหัส')->color('gray'),
                TextColumn::make('data_scope')->label('ขอบเขตข้อมูล')->badge()
                    ->formatStateUsing(fn (string $state) => DataScope::LABELS[$state] ?? $state),
                TextColumn::make('permissions_count')->label('จำนวนสิทธิ์')->counts('permissions'),
                TextColumn::make('users_count')->label('ผู้ใช้')->counts('users'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
