<?php

namespace App\Filament\Resources\WarningLetters\Schemas;

use App\Models\Employee;
use App\Models\WarningLetter;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class WarningLetterForm
{
    public static function configure(Schema $schema): Schema
    {
        $years = collect(range(now()->year + 1, now()->year - 3))->mapWithKeys(fn (int $year) => [$year => 'ปี '.($year + 543)])->all();

        return $schema
            ->components([
                Section::make('ใบเตือน')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('employee_id')->label('พนักงาน')
                            ->relationship('employee', 'first_name', fn (Builder $query) => $query->visibleTo(auth()->user()))
                            ->getOptionLabelFromRecordUsing(fn (Employee $record) => "{$record->employee_code} {$record->full_name}")
                            ->searchable(['employee_code', 'first_name', 'last_name', 'nickname'])
                            ->required(),
                        Select::make('year')->label('นับเป็นสถิติของปี')->options($years)->default(now()->year)->required()
                            ->helperText('โบนัสคิดจากใบเตือนของปีนี้'),
                        Select::make('category')->label('เรื่อง')->options(WarningLetter::CATEGORIES)->required()->live(),
                        Select::make('sequence')->label('มาสาย ครั้งที่')
                            ->options([1 => 'ครั้งที่ 1 (ครบ 90 นาที)', 2 => 'ครั้งที่ 2 (ครบ 180 นาที)', 3 => 'ครั้งที่ 3 (ครบ 270 นาที)', WarningLetter::LATE_SERIOUS => 'ผิดร้ายแรง (ครบ 360 นาที)'])
                            ->visible(fn (Get $get) => $get('category') === 'late')
                            ->required(fn (Get $get) => $get('category') === 'late'),
                        TextInput::make('subject')->label('หัวข้อเรื่อง')->maxLength(255)
                            ->visible(fn (Get $get) => filled($get('category')) && $get('category') !== 'late')
                            ->helperText('ใบเตือน "เรื่องเดียวกัน" ต้องใช้หัวข้อเดียวกัน — ครั้งที่ 2 หักโบนัสเพิ่ม, ครั้งที่ 3 ไม่พิจารณาโบนัส'),
                        Select::make('kind')->label('ประเภท')->options(WarningLetter::KINDS)->default('written')->required()
                            ->helperText('เตือนด้วยวาจาไม่มีผลต่อโบนัส'),
                        DatePicker::make('issued_date')->label('วันที่ออกใบเตือน')->native(false)->displayFormat('d/m/Y'),
                        Select::make('status')->label('สถานะ')->options(WarningLetter::STATUSES)->default('issued')->required(),
                        Textarea::make('detail')->label('รายละเอียด')->rows(3)->maxLength(2000)->columnSpanFull(),
                    ]),
            ]);
    }
}
