<?php

namespace App\Filament\Resources\TimeAdjustments\Tables;

use App\Filament\Pages\PendingWork;
use App\Filament\Support\ApprovalActions;
use App\Models\TimeAdjustment;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TimeAdjustmentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('work_date', 'desc')
            ->columns([
                TextColumn::make('employee.first_name')->label('พนักงาน')
                    ->formatStateUsing(fn (TimeAdjustment $record) => $record->employee?->full_name)
                    ->description(fn (TimeAdjustment $record) => $record->employee?->employee_code)
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('employee', fn (Builder $q) => $q
                        ->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('nickname', 'like', "%{$search}%")->orWhere('employee_code', 'like', "%{$search}%"))),
                TextColumn::make('work_date')->label('วันที่')->date('d/m/Y')->sortable(),
                TextColumn::make('direction')->label('ประเภท')->badge()->color('gray')
                    ->formatStateUsing(fn (string $state) => TimeAdjustment::DIRECTIONS[$state] ?? $state),
                TextColumn::make('punch_time')->label('เวลา')->formatStateUsing(fn (string $state) => substr($state, 0, 5)),
                TextColumn::make('status')->label('สถานะ')->badge()
                    ->formatStateUsing(fn (string $state) => TimeAdjustment::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => TimeAdjustment::STATUS_COLORS[$state] ?? 'gray')
                    ->description(fn (TimeAdjustment $record) => $record->awaitsSecond() ? 'ลำดับ 1 อนุมัติแล้ว · รอลำดับ 2' : $record->decision_note),
                TextColumn::make('decided_by_name')->label('ผู้อนุมัติ')->placeholder('—')->toggleable(),
                TextColumn::make('reason')->label('เหตุผล')->limit(50),
            ])
            ->filters([
                Filter::make('awaiting')->label('รอฉันอนุมัติ')->toggle()->default(fn ($livewire) => $livewire instanceof PendingWork)
                    ->query(fn (Builder $query) => $query->awaiting(auth()->user())),
                SelectFilter::make('status')->label('สถานะ')->options(TimeAdjustment::STATUSES),
            ])
            ->recordActions([
                ...ApprovalActions::make(fn (TimeAdjustment $record) => $record->syncPunch()),
            ])
            ->recordUrl(null); // ทะเบียนอ่านอย่างเดียว: คลิกแถวไม่เปิดหน้าแก้ไข
    }
}
