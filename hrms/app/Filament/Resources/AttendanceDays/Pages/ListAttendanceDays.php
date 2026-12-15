<?php

namespace App\Filament\Resources\AttendanceDays\Pages;

use App\Filament\Forms\DateFilter;
use App\Filament\Resources\AttendanceDays\AttendanceDayResource;
use App\Services\AttendanceProcessor;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListAttendanceDays extends ListRecords
{
    protected static string $resource = AttendanceDayResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('process')
                ->label('ประมวลผลใหม่')
                ->icon('heroicon-o-arrow-path')
                ->visible(fn () => auth()->user()->can('attendance.process'))
                ->modalDescription('คำนวณสรุปเวลาจากข้อมูลสแกนใหม่ (หลังแก้กะ/วันหยุด/PIN พนักงาน) — วันที่ล็อกแล้วจะไม่ถูกแก้')
                ->schema([
                    DateFilter::make('range')->label('ช่วงวันที่')->required()
                        ->default(['from' => now()->startOfMonth()->toDateString(), 'until' => now()->toDateString()]),
                ])
                ->action(function (array $data, AttendanceProcessor $processor) {
                    $from = CarbonImmutable::parse($data['range']['from']);
                    $to = CarbonImmutable::parse($data['range']['until'] ?? $data['range']['from']);
                    if ($from->diffInDays($to) > 62) {
                        Notification::make()->title('เลือกช่วงไม่เกิน 2 เดือนต่อครั้ง')->danger()->send();

                        return;
                    }

                    $count = $processor->processRange($from, $to);
                    Notification::make()->title("ประมวลผลแล้ว {$count} รายการ")->success()->send();
                }),
        ];
    }
}
