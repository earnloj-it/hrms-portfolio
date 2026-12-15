<?php

namespace App\Filament\Resources\WarningLetters\Pages;

use App\Filament\Resources\WarningLetters\WarningLetterResource;
use App\Services\LateService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListWarningLetters extends ListRecords
{
    protected static string $resource = WarningLetterResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // ย้ายมาจากหน้าสายสะสม (หน้าดูข้อมูล ไม่มีปุ่มแก้) — ตัวเลขที่ใช้ตัดสินดูได้ที่หน้านั้น
            Action::make('syncWarnings')->label('เสนอใบเตือนมาสายที่ถึงเกณฑ์')->icon('heroicon-o-bell-alert')->color('gray')
                ->visible(fn () => auth()->user()->can('warning.create'))
                ->modalDescription('ระบบจะสร้างใบเตือนสถานะ "รอออกใบเตือน" ให้คนที่เวลาสายสะสมถึงเกณฑ์แล้วแต่ยังไม่มีใบเตือน — ตรวจแล้วกดออกจริงในตารางนี้')
                ->modalSubmitActionLabel('เสนอใบเตือน')
                ->schema([TextInput::make('year')->label('ปี (ค.ศ.)')->integer()->minValue(2020)->maxValue(now()->year)->default(now()->year)->required()])
                ->action(function (array $data) {
                    abort_unless(auth()->user()->can('warning.create'), 403);
                    $created = app(LateService::class)->syncWarnings((int) $data['year']);
                    Notification::make()->title($created ? "เสนอใบเตือนใหม่ {$created} ใบ" : 'ไม่มีใบเตือนใหม่')->success()->send();
                }),
            CreateAction::make(),
        ];
    }
}
