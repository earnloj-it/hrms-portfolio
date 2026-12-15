<?php

namespace App\Filament\Resources\Devices\Tables;

use App\Models\Device;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DevicesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->poll('30s')
            ->columns([
                TextColumn::make('name')->label('ชื่อเครื่อง')->searchable()
                    ->description(fn (Device $record) => $record->location),
                TextColumn::make('site.name')->label('ไซต์งาน')->placeholder('—'),
                TextColumn::make('sn')->label('Serial Number')->searchable()->copyable(),
                TextColumn::make('online')->label('สถานะ')->badge()
                    ->state(fn (Device $record) => $record->isOnline() ? 'ออนไลน์' : 'ออฟไลน์')
                    ->color(fn (string $state) => $state === 'ออนไลน์' ? 'success' : 'danger'),
                TextColumn::make('last_seen_at')->label('ติดต่อล่าสุด')->since()->placeholder('ยังไม่เคยเชื่อมต่อ')->sortable(),
                TextColumn::make('last_ip')->label('IP')->toggleable(),
                TextColumn::make('push_version')->label('Push ver.')->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')->label('เปิดรับ')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
