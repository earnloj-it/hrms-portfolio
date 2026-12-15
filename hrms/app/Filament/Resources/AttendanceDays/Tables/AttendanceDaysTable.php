<?php

namespace App\Filament\Resources\AttendanceDays\Tables;

use App\Filament\Forms\DateFilter;
use App\Models\AttendanceDay;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AttendanceDaysTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('work_date', 'desc')
            ->columns([
                TextColumn::make('work_date')->label('วันที่')->date('d/m/Y')->sortable()
                    ->description(fn (AttendanceDay $record) => $record->work_date->locale('th')->dayName),
                TextColumn::make('employee.first_name')->label('พนักงาน')
                    ->formatStateUsing(fn (AttendanceDay $record) => $record->employee?->full_name)
                    ->description(fn (AttendanceDay $record) => $record->employee?->employee_code)
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('employee', fn (Builder $q) => $q
                        ->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('nickname', 'like', "%{$search}%")->orWhere('employee_code', 'like', "%{$search}%"))),
                TextColumn::make('employee.department.name')->label('หน่วยงาน')->toggleable(),
                TextColumn::make('status')->label('สถานะ')->badge()
                    ->formatStateUsing(fn (string $state) => AttendanceDay::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => AttendanceDay::STATUS_COLORS[$state] ?? 'gray'),
                TextColumn::make('first_in')->label('เข้า')->dateTime('H:i')->placeholder('—'),
                TextColumn::make('last_out')->label('ออก')->dateTime('H:i')->placeholder('—'),
                TextColumn::make('late_minutes')->label('สาย (นาที)')->alignEnd()
                    ->formatStateUsing(fn (int $state) => $state ?: '')->color('warning'),
                TextColumn::make('early_leave_minutes')->label('ออกก่อน (นาที)')->alignEnd()
                    ->formatStateUsing(fn (int $state) => $state ?: '')->toggleable(),
                TextColumn::make('worked_minutes')->label('ชม.ทำงาน')->alignEnd()
                    ->formatStateUsing(fn (int $state) => $state ? sprintf('%d:%02d', intdiv($state, 60), $state % 60) : ''),
                TextColumn::make('absent_days')->label('ขาด (วัน)')->alignEnd()
                    ->formatStateUsing(fn ($state) => (float) $state ?: '')->color('danger'),
                TextColumn::make('leave_days')->label('ลา (วัน)')->alignEnd()
                    ->formatStateUsing(fn ($state) => (float) $state ?: '')
                    ->description(fn (AttendanceDay $record) => $record->leaveType?->name)->color('info'),
                TextColumn::make('ot_minutes')->label('OT (ชม.)')->alignEnd()
                    ->formatStateUsing(fn (int $state) => $state ? sprintf('%d:%02d', intdiv($state, 60), $state % 60) : ''),
                TextColumn::make('punch_count')->label('สแกน')->alignEnd()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('shift.name')->label('กะ')->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_locked')->label('ล็อก')->boolean()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                DateFilter::rangeFilter('work_date'),
                SelectFilter::make('status')->label('สถานะ')->options(AttendanceDay::STATUSES)->multiple(),
                SelectFilter::make('department')->label('หน่วยงาน')->relationship('employee.department', 'name')->searchable()->preload(),
            ], layout: FiltersLayout::AboveContent)
            ->deferFilters(false);
    }
}
