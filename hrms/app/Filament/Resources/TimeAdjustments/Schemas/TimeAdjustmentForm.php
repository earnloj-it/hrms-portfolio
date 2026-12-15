<?php

namespace App\Filament\Resources\TimeAdjustments\Schemas;

use App\Models\Employee;
use App\Models\TimeAdjustment;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class TimeAdjustmentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('คำขอปรับเวลา')
                    ->description('ใช้เมื่อลืมสแกน เครื่องสแกนขัดข้อง หรือออกปฏิบัติงานนอกสถานที่ — อนุมัติแล้วระบบจะเพิ่มเวลานี้เป็นการลงเวลาแบบ "บันทึกมือ"')
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('employee_id')->label('พนักงาน')
                            ->relationship('employee', 'first_name', fn (Builder $query) => $query->visibleTo(auth()->user())->where('status', '!=', 'resigned'))
                            ->getOptionLabelFromRecordUsing(fn (Employee $record) => "{$record->employee_code} {$record->full_name}")
                            ->searchable(['employee_code', 'first_name', 'last_name', 'nickname'])
                            ->default(fn () => auth()->user()->employee_id)
                            ->disabled(fn () => ! auth()->user()->canAny(['adjust.manage', 'adjust.approve']))
                            ->dehydrated()
                            ->required(),
                        DatePicker::make('work_date')->label('วันที่')->native(false)->displayFormat('d/m/Y')->required()->maxDate(now()),
                        Select::make('direction')->label('ประเภท')->options(TimeAdjustment::DIRECTIONS)->required(),
                        TimePicker::make('punch_time')->label('เวลา')->seconds(false)->required(),
                        Textarea::make('reason')->label('เหตุผล')->rows(2)->required()->maxLength(1000)->columnSpanFull(),
                    ]),
            ]);
    }
}
