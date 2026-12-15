<?php

namespace App\Filament\Resources\HrNotifications;

use App\Filament\Clusters\Requests;
use App\Filament\Resources\HrNotifications\Pages\ListHrNotifications;
use App\Models\HrNotification;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** ข้อความ LINE ที่ระบบส่งผ่าน n8n (ข้อกำหนด 8): เวลาส่ง ผลการส่ง เวลาที่กด — ตัวเลขบนเมนู = ส่งไม่สำเร็จครบ 3 ครั้ง (ข้อ 8.8) */
class HrNotificationResource extends Resource
{
    protected static ?string $model = HrNotification::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static ?string $cluster = Requests::class;

    protected static ?int $navigationSort = 11;

    protected static ?string $modelLabel = 'ข้อความแจ้งเตือน LINE';

    protected static ?string $pluralModelLabel = 'ข้อความแจ้งเตือน LINE';

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('activity.view') ?? false;
    }

    public static function getNavigationBadge(): ?string
    {
        return HrNotification::where('status', 'failed')->count() ?: null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('สร้างเมื่อ')->dateTime('d/m/Y H:i'),
                TextColumn::make('code')->label('รหัส')->badge()->color('gray'),
                TextColumn::make('level')->label('ระดับ')->formatStateUsing(fn (string $state) => HrNotification::LEVELS[$state] ?? $state),
                TextColumn::make('employee.first_name')->label('ผู้รับ')->formatStateUsing(fn (HrNotification $record) => $record->employee?->full_name),
                TextColumn::make('title')->label('เรื่อง')->description(fn (HrNotification $record) => $record->body)->wrap(),
                TextColumn::make('status')->label('ผลการส่ง')->badge()
                    ->formatStateUsing(fn (string $state) => HrNotification::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => ['sent' => 'success', 'failed' => 'danger', 'queued' => 'warning'][$state] ?? 'gray')
                    ->description(fn (HrNotification $record) => $record->error),
                TextColumn::make('sent_at')->label('ส่งเมื่อ')->dateTime('d/m/Y H:i')->placeholder('—'),
                TextColumn::make('clicked_at')->label('กดเมื่อ')->dateTime('d/m/Y H:i')->placeholder('—'),
            ])
            ->filters([SelectFilter::make('status')->label('ผลการส่ง')->options(HrNotification::STATUSES)])
            ->recordActions([
                Action::make('retry')->label('ส่งใหม่')->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (HrNotification $record) => $record->status === 'failed')
                    ->action(fn (HrNotification $record) => $record->update(['status' => 'queued', 'attempts' => 0, 'created_at' => now()])),
            ])
            ->recordUrl(null);
    }

    public static function getPages(): array
    {
        return ['index' => ListHrNotifications::route('/')];
    }
}
