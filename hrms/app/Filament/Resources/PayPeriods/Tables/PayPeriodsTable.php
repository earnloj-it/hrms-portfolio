<?php

namespace App\Filament\Resources\PayPeriods\Tables;

use App\Models\AttendanceDay;
use App\Models\PayPeriod;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PayPeriodsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('start_date', 'desc')
            ->paginated(false)
            ->columns([
                TextColumn::make('start_date')->label('งวด')->sortable()
                    ->formatStateUsing(fn (PayPeriod $record) => $record->label)
                    ->description(fn (PayPeriod $record) => $record->start_date->format('d/m/Y').' – '.$record->end_date->format('d/m/Y')),
                TextColumn::make('status')->label('สถานะ')->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'locked' ? 'ล็อกแล้ว' : 'เปิดอยู่')
                    ->color(fn (string $state) => $state === 'locked' ? 'danger' : 'success'),
                TextColumn::make('days')->label('รายการสรุปเวลา')->alignEnd()
                    ->state(fn (PayPeriod $record) => AttendanceDay::whereBetween('work_date', [$record->start_date, $record->end_date])->count()),
                TextColumn::make('pending')->label('คำขอค้างอนุมัติ')
                    ->state(fn (PayPeriod $record) => collect($record->pendingCounts())->filter()
                        ->map(fn ($count, $label) => "{$label} {$count}")->implode(' · ') ?: '—')
                    ->color(fn (string $state) => $state === '—' ? 'gray' : 'warning'),
                TextColumn::make('locker.name')->label('ล็อกโดย')->placeholder('—')
                    ->description(fn (PayPeriod $record) => $record->locked_at?->format('d/m/Y H:i')),
            ])
            ->recordActions([
                Action::make('lock')->label('ล็อกงวด')->icon('heroicon-o-lock-closed')->color('danger')
                    ->visible(fn (PayPeriod $record) => ! $record->isLocked() && auth()->user()->can('period.manage'))
                    ->requiresConfirmation()
                    ->modalHeading(fn (PayPeriod $record) => "ล็อกงวด {$record->label}")
                    ->modalDescription(function (PayPeriod $record) {
                        $pending = collect($record->pendingCounts())->filter()->map(fn ($count, $label) => "{$label} {$count} ใบ")->implode(', ');

                        return 'ระบบจะคำนวณสรุปเวลาทั้งงวดครั้งสุดท้ายแล้วตรึงไว้ — หลังล็อก ยื่น/อนุมัติ ลา OT ปรับเวลา ของงวดนี้ไม่ได้'
                            .($pending ? " ⚠️ ยังมีคำขอค้างอนุมัติ: {$pending} (จะไม่ถูกนับ)" : '')
                            .($record->end_date->isFuture() ? ' ⚠️ งวดนี้ยังไม่สิ้นเดือน' : '');
                    })
                    ->action(function (PayPeriod $record) {
                        abort_unless(auth()->user()->can('period.manage'), 403);
                        $record->lock(auth()->user());
                        Notification::make()->title("ล็อกงวด {$record->label} แล้ว")->success()->send();
                    }),

                Action::make('unlock')->label('ปลดล็อก')->icon('heroicon-o-lock-open')->color('gray')
                    ->visible(fn (PayPeriod $record) => $record->isLocked() && auth()->user()->can('period.manage'))
                    ->requiresConfirmation()
                    ->modalDescription('ปลดล็อกแล้วข้อมูลเวลาของงวดนี้จะถูกคำนวณทับได้อีก — ถ้าส่งข้อมูลให้บัญชีไปแล้วต้องส่งใหม่')
                    ->action(function (PayPeriod $record) {
                        abort_unless(auth()->user()->can('period.manage'), 403);
                        $record->unlock();
                        Notification::make()->title("ปลดล็อกงวด {$record->label} แล้ว")->success()->send();
                    }),
            ]);
    }
}
