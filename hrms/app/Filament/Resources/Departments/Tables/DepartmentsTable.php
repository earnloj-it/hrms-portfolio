<?php

namespace App\Filament\Resources\Departments\Tables;

use App\Models\Department;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DepartmentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->label('รหัส')->searchable()->sortable(),
                TextColumn::make('name')->label('หน่วยงาน')->searchable()->sortable(),
                TextColumn::make('type')->label('ประเภท')->badge()
                    ->formatStateUsing(fn (string $state) => Department::TYPES[$state] ?? $state)
                    ->color(fn (string $state) => $state === 'project' ? 'warning' : 'gray'),
                TextColumn::make('site.name')->label('ไซต์งานหลัก')->placeholder('—'),
                TextColumn::make('head.full_name')->label('หัวหน้า / PM')->placeholder('—'),
                TextColumn::make('director.full_name')->label('กรรมการที่กำกับ')->placeholder('—'),
                TextColumn::make('parent.name')->label('สังกัดภายใต้')->placeholder('—'),
                TextColumn::make('employees_count')->label('พนักงาน')->counts('employees')->sortable(),
                IconColumn::make('requires_scan')->label('ต้องสแกนนิ้ว')->boolean(),
                IconColumn::make('is_active')->label('ใช้งาน')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
