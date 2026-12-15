<?php

namespace App\Filament\Resources\LeaveTypes\Tables;

use App\Models\Employee;
use App\Models\LeaveType;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LeaveTypesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->label('รหัส'),
                TextColumn::make('name')->label('ประเภทการลา')->searchable()
                    ->description(fn (LeaveType $record) => $record->sharesQuotaWith ? 'ใช้โควตาร่วมกับ '.$record->sharesQuotaWith->name : null),
                IconColumn::make('is_paid')->label('ได้ค่าจ้าง')->boolean(),
                TextColumn::make('advance_days')->label('ล่วงหน้า')->suffix(' วัน'),
                TextColumn::make('retro_days')->label('ย้อนหลัง')->suffix(' วัน'),
                TextColumn::make('quota')->label('โควตา (วัน/ปี)')->wrap()
                    ->state(fn (LeaveType $record) => collect($record->quota_rules ?? [])
                        ->groupBy('employment_type')
                        ->map(fn ($rules, $type) => (Employee::TYPES[$type] ?? $type).': '.$rules->sortBy('min_months')
                            ->map(fn ($rule) => "{$rule['min_months']} ด.→{$rule['days']}")->implode(', '))
                        ->implode(' | ') ?: ($record->shares_quota_with_id ? 'ตามประเภทหลัก' : ($record->is_paid ? 'ไม่มีสิทธิ์' : 'ไม่จำกัด'))),
                IconColumn::make('is_active')->label('ใช้งาน')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
