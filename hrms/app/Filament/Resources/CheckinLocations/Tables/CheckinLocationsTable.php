<?php

namespace App\Filament\Resources\CheckinLocations\Tables;

use App\Models\CheckinLocation;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class CheckinLocationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('จุดลงเวลา')->searchable(),
                TextColumn::make('site.name')->label('ไซต์งาน')->placeholder('—')->sortable(),
                TextColumn::make('radius_m')->label('รัศมี')->suffix(' ม.')->alignEnd(),
                TextColumn::make('latitude')->label('พิกัด')
                    ->formatStateUsing(fn (CheckinLocation $record) => number_format($record->latitude, 5).', '.number_format($record->longitude, 5))
                    ->url(fn (CheckinLocation $record) => "https://www.google.com/maps?q={$record->latitude},{$record->longitude}", shouldOpenInNewTab: true),
                IconColumn::make('allow_all_employees')->label('ทุกคนลงได้')->boolean(),
                TextColumn::make('departments.name')->label('หน่วยงานที่ได้สิทธิ์')->badge()->placeholder('—'),
                TextColumn::make('sites.name')->label('ไซต์อื่นที่ได้สิทธิ์')->badge()->placeholder('—'),
                TextColumn::make('employees_count')->label('สิทธิ์เพิ่มรายคน')->counts('employees')->alignEnd(),
                IconColumn::make('is_active')->label('ใช้งาน')->boolean(),
            ])
            ->filters([
                SelectFilter::make('site_id')->label('ไซต์งาน')->relationship('site', 'name'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
