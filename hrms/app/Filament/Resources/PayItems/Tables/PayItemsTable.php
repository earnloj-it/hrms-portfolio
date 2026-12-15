<?php

namespace App\Filament\Resources\PayItems\Tables;

use App\Models\PayItem;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PayItemsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->paginated([50, 100])
            ->columns([
                TextColumn::make('code')->label('รหัส')->searchable()->sortable(),
                TextColumn::make('name')->label('รายการ')->searchable()->description(fn (PayItem $record) => $record->name_en),
                TextColumn::make('side')->label('ฝั่ง')->badge()
                    ->formatStateUsing(fn (string $state) => PayItem::SIDES[$state] ?? $state)
                    ->color(fn (string $state) => $state === 'income' ? 'success' : 'danger'),
                TextColumn::make('calc_type')->label('รูปแบบ')->formatStateUsing(fn (string $state) => PayItem::CALC_TYPES[$state] ?? $state),
                IconColumn::make('is_taxable')->label('คิดภาษี')->boolean(),
                IconColumn::make('is_sso_base')->label('ฐาน ปกส.')->boolean(),
                IconColumn::make('is_active')->label('ใช้งาน')->boolean(),
            ])
            ->filters([
                SelectFilter::make('side')->label('ฝั่ง')->options(PayItem::SIDES),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
