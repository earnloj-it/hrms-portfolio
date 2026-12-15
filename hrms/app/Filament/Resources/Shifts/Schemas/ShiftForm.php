<?php

namespace App\Filament\Resources\Shifts\Schemas;

use App\Models\Shift;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ShiftForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('กะการทำงาน')
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('code')->label('รหัสกะ')->required()->maxLength(20)->unique(ignoreRecord: true),
                        TextInput::make('name')->label('ชื่อกะ')->required()->maxLength(255)->columnSpan(3),
                        TimePicker::make('start_time')->label('เวลาเข้างาน')->seconds(false)->required(),
                        TimePicker::make('end_time')->label('เวลาเลิกงาน')->seconds(false)->required()->after('start_time')
                            ->helperText('ยังไม่รองรับกะข้ามคืน'),
                        TimePicker::make('break_start')->label('เริ่มพัก')->seconds(false),
                        TimePicker::make('break_end')->label('เลิกพัก')->seconds(false)->after('break_start'),
                        CheckboxList::make('work_days')->label('วันทำงาน')->options(Shift::WEEKDAYS)->columns(7)
                            ->required()->default([1, 2, 3, 4, 5, 6])->columnSpanFull()
                            ->helperText('วันที่ไม่ติ๊ก = วันหยุดประจำสัปดาห์'),
                        TextInput::make('late_grace_minutes')->label('อนุโลมสาย (นาที)')->numeric()->minValue(0)->maxValue(120)->default(0)
                            ->helperText('0 = เริ่มนับสายทันที (ค่าเดิมใน LegacyHR)'),
                        Toggle::make('is_default')->label('กะเริ่มต้น')->helperText('ใช้กับพนักงานที่ไม่ได้ระบุกะ')->inline(false),
                        Toggle::make('is_active')->label('ใช้งาน')->default(true)->inline(false),
                    ]),
            ]);
    }
}
