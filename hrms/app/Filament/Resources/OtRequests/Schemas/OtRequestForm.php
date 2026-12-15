<?php

namespace App\Filament\Resources\OtRequests\Schemas;

use App\Models\Employee;
use App\Models\OtRequest;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class OtRequestForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('คำขอทำงานล่วงเวลา (OT)')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('employee_id')->label('พนักงาน')
                            ->relationship('employee', 'first_name', fn (Builder $query) => $query->visibleTo(auth()->user())->where('status', '!=', 'resigned'))
                            ->getOptionLabelFromRecordUsing(fn (Employee $record) => "{$record->employee_code} {$record->full_name}")
                            ->searchable(['employee_code', 'first_name', 'last_name', 'nickname'])
                            ->default(fn () => auth()->user()->employee_id)
                            // หัวหน้า (ot.approve) ขอ OT ให้ลูกทีมได้ — พนักงานทั่วไปขอได้เฉพาะของตัวเอง
                            ->disabled(fn () => ! auth()->user()->canAny(['ot.manage', 'ot.approve']))
                            ->dehydrated()
                            ->required(),
                        DatePicker::make('work_date')->label('วันที่ทำ OT')->native(false)->displayFormat('d/m/Y')->required(),
                        Select::make('rate')->label('ประเภท OT')->options(OtRequest::RATES)->required()->default('1.5'),
                        TimePicker::make('start_time')->label('ตั้งแต่เวลา')->seconds(false)->required(),
                        TimePicker::make('end_time')->label('ถึงเวลา')->seconds(false)->required()->after('start_time')
                            ->helperText('ยังไม่รองรับ OT ข้ามเที่ยงคืน — ให้แยกเป็น 2 ใบ'),
                        Textarea::make('reason')->label('งานที่ทำ / เหตุผล')->rows(2)->required()->maxLength(1000)->columnSpanFull(),
                    ]),
            ]);
    }
}
