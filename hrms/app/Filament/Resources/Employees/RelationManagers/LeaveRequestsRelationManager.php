<?php

namespace App\Filament\Resources\Employees\RelationManagers;

use App\Filament\Forms\DateFilter;
use App\Models\LeaveRequest;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** ประวัติการลาของพนักงาน (อ่านอย่างเดียว — ยื่น/อนุมัติทำที่เมนู ลา / OT) */
class LeaveRequestsRelationManager extends RelationManager
{
    protected static string $relationship = 'leaveRequests';

    protected static ?string $title = 'ประวัติการลา';

    protected static ?string $modelLabel = 'ใบลา';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('leave.view');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('start_date', 'desc')
            ->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('leaveType.name')->label('ประเภทการลา'),
                TextColumn::make('start_date')->label('วันที่ลา')->sortable()
                    ->formatStateUsing(fn (LeaveRequest $record) => $record->start_date->format('d/m/Y')
                        .($record->start_date->equalTo($record->end_date) ? '' : ' – '.$record->end_date->format('d/m/Y')))
                    ->description(fn (LeaveRequest $record) => $record->day_part === 'full' ? null : LeaveRequest::DAY_PARTS[$record->day_part]),
                TextColumn::make('days')->label('จำนวนวัน')->alignEnd()
                    ->formatStateUsing(fn ($state) => rtrim(rtrim(number_format((float) $state, 1), '0'), '.')),
                TextColumn::make('status')->label('สถานะ')->badge()
                    ->formatStateUsing(fn (string $state) => LeaveRequest::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => LeaveRequest::STATUS_COLORS[$state] ?? 'gray'),
                TextColumn::make('reason')->label('เหตุผล')->limit(50)->placeholder('—'),
            ])
            ->filters([
                DateFilter::yearFilter('start_date', default: false),
                SelectFilter::make('status')->label('สถานะ')->options(LeaveRequest::STATUSES),
            ], layout: FiltersLayout::AboveContent)
            ->deferFilters(false);
    }
}
