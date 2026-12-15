<?php

namespace App\Filament\Resources\OtRequests\Tables;

use App\Filament\Pages\PendingWork;
use App\Filament\Support\ApprovalActions;
use App\Models\OtRequest;
use App\Services\AttendanceProcessor;
use App\Support\TimeBar;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class OtRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('work_date', 'desc')
            ->columns([
                TextColumn::make('employee.first_name')->label('พนักงาน')
                    ->formatStateUsing(fn (OtRequest $record) => $record->employee?->full_name)
                    ->description(fn (OtRequest $record) => $record->employee?->employee_code)
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('employee', fn (Builder $q) => $q
                        ->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('nickname', 'like', "%{$search}%")->orWhere('employee_code', 'like', "%{$search}%"))),
                TextColumn::make('work_date')->label('วันที่')->date('d/m/Y')->sortable()
                    ->description(fn (OtRequest $record) => substr($record->start_time, 0, 5).' – '.substr($record->end_time, 0, 5)),
                TextColumn::make('rate')->label('อัตรา')->formatStateUsing(fn ($state) => 'x'.number_format((float) $state, 1))->badge()->color('gray'),
                TextColumn::make('requested_minutes')->label('ขอ (ชม.)')->alignEnd()->formatStateUsing(fn ($state) => TimeBar::hhmm((int) $state)),
                TextColumn::make('actual_minutes')->label('จริงตามสแกน (ชม.)')->alignEnd()->placeholder('—')
                    ->formatStateUsing(fn ($state) => TimeBar::hhmm((int) $state))
                    ->color(fn (OtRequest $record) => $record->actual_minutes !== null && $record->actual_minutes < $record->requested_minutes ? 'warning' : null),
                TextColumn::make('status')->label('สถานะ')->badge()
                    ->formatStateUsing(fn (string $state) => OtRequest::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => OtRequest::STATUS_COLORS[$state] ?? 'gray')
                    ->description(fn (OtRequest $record) => $record->decision_note),
                TextColumn::make('decided_by_name')->label('ผู้อนุมัติ')->placeholder('—')->toggleable(),
                TextColumn::make('reason')->label('งานที่ทำ')->limit(40)->toggleable(),
            ])
            ->filters([
                Filter::make('awaiting')->label('รอฉันอนุมัติ')->toggle()->default(fn ($livewire) => $livewire instanceof PendingWork)
                    ->query(fn (Builder $query) => $query->awaiting(auth()->user())),
                SelectFilter::make('status')->label('สถานะ')->options(OtRequest::STATUSES),
            ])
            ->recordActions([
                ...ApprovalActions::make(fn (OtRequest $record) => app(AttendanceProcessor::class)
                    ->processRange($record->work_date, $record->work_date, collect([$record->employee]))),
            ])
            ->recordUrl(null); // ทะเบียนอ่านอย่างเดียว: คลิกแถวไม่เปิดหน้าแก้ไข
    }
}
