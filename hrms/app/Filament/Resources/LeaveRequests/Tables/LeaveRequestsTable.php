<?php

namespace App\Filament\Resources\LeaveRequests\Tables;

use App\Filament\Pages\PendingWork;
use App\Filament\Support\ApprovalActions;
use App\Models\LeaveRequest;
use App\Services\LeaveService;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LeaveRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('start_date', 'desc')
            ->columns([
                TextColumn::make('employee.first_name')->label('พนักงาน')
                    ->formatStateUsing(fn (LeaveRequest $record) => $record->employee?->full_name)
                    ->description(fn (LeaveRequest $record) => $record->employee?->employee_code)
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('employee', fn (Builder $q) => $q
                        ->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('nickname', 'like', "%{$search}%")->orWhere('employee_code', 'like', "%{$search}%"))),
                TextColumn::make('leaveType.name')->label('ประเภท'),
                TextColumn::make('start_date')->label('วันที่ลา')->sortable()
                    ->formatStateUsing(fn (LeaveRequest $record) => $record->start_date->equalTo($record->end_date)
                        ? $record->start_date->format('d/m/Y')
                        : $record->start_date->format('d/m/Y').' – '.$record->end_date->format('d/m/Y'))
                    ->description(fn (LeaveRequest $record) => $record->day_part !== 'full' ? LeaveRequest::DAY_PARTS[$record->day_part] : null),
                TextColumn::make('days')->label('วัน')->alignEnd(),
                TextColumn::make('status')->label('สถานะ')->badge()
                    ->formatStateUsing(fn (string $state) => LeaveRequest::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => LeaveRequest::STATUS_COLORS[$state] ?? 'gray')
                    ->description(fn (LeaveRequest $record) => $record->awaitsSecond() ? 'ลำดับ 1 อนุมัติแล้ว · รอลำดับ 2' : $record->decision_note),
                TextColumn::make('decided_by_name')->label('ผู้อนุมัติ')->placeholder('—')->toggleable(),
                TextColumn::make('reason')->label('เหตุผล')->limit(40)->toggleable(),
                TextColumn::make('created_at')->label('ยื่นเมื่อ')->dateTime('d/m/Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('awaiting')->label('รอฉันอนุมัติ')->toggle()->default(fn ($livewire) => $livewire instanceof PendingWork)
                    ->query(fn (Builder $query) => $query->awaiting(auth()->user())),
                SelectFilter::make('status')->label('สถานะ')->options(LeaveRequest::STATUSES),
                SelectFilter::make('leave_type_id')->label('ประเภท')->relationship('leaveType', 'name'),
            ])
            ->recordActions([
                ...ApprovalActions::make(fn (LeaveRequest $record) => app(LeaveService::class)->reprocess($record)),
            ])
            ->recordUrl(null); // ทะเบียนอ่านอย่างเดียว: คลิกแถวไม่เปิดหน้าแก้ไข
    }
}
