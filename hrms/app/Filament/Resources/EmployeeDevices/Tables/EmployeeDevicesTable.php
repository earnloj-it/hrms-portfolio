<?php

namespace App\Filament\Resources\EmployeeDevices\Tables;

use App\Models\EmployeeDevice;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EmployeeDevicesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('employee.first_name')->label('พนักงาน')
                    ->formatStateUsing(fn (EmployeeDevice $record) => $record->employee?->full_name)
                    ->description(fn (EmployeeDevice $record) => $record->employee?->employee_code)
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('employee', fn (Builder $q) => $q
                        ->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('nickname', 'like', "%{$search}%")->orWhere('employee_code', 'like', "%{$search}%"))),
                TextColumn::make('label')->label('อุปกรณ์'),
                TextColumn::make('status')->label('สถานะ')->badge()
                    ->formatStateUsing(fn (string $state) => EmployeeDevice::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => EmployeeDevice::STATUS_COLORS[$state] ?? 'gray'),
                TextColumn::make('created_at')->label('ลงทะเบียน')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('last_used_at')->label('ใช้ล่าสุด')->since()->placeholder('ยังไม่เคยใช้'),
            ])
            ->filters([
                SelectFilter::make('status')->label('สถานะ')->options(EmployeeDevice::STATUSES)->default('pending'),
            ])
            ->recordActions([
                Action::make('approve')->label('อนุมัติเครื่องนี้')->icon('heroicon-o-check-circle')->color('success')
                    ->visible(fn (EmployeeDevice $record) => $record->status !== 'approved' && auth()->user()->can('checkin.manage'))
                    ->requiresConfirmation()
                    ->modalDescription('เครื่องเดิมของพนักงานคนนี้จะถูกยกเลิกทันที (1 คน ใช้ได้ 1 เครื่อง)')
                    ->action(function (EmployeeDevice $record) {
                        abort_unless(auth()->user()->can('checkin.manage'), 403);
                        $record->approve(auth()->user());
                        Notification::make()->title('อนุมัติแล้ว')->success()->send();
                    }),
                Action::make('revoke')->label('ยกเลิก')->icon('heroicon-o-no-symbol')->color('danger')
                    ->visible(fn (EmployeeDevice $record) => $record->status !== 'revoked' && auth()->user()->can('checkin.manage'))
                    ->requiresConfirmation()
                    ->action(function (EmployeeDevice $record) {
                        abort_unless(auth()->user()->can('checkin.manage'), 403);
                        $record->update(['status' => 'revoked']);
                        Notification::make()->title('ยกเลิกแล้ว')->success()->send();
                    }),
            ]);
    }
}
