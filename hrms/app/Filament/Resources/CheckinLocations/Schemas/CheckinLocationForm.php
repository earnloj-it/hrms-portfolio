<?php

namespace App\Filament\Resources\CheckinLocations\Schemas;

use App\Models\Employee;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CheckinLocationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('จุดลงเวลา')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')->label('ชื่อจุด')->required()->maxLength(255)->placeholder('เช่น หน้างาน Alpha, แคมป์คนงาน'),
                        Select::make('site_id')->label('สำนักงาน/ไซต์งาน')->relationship('site', 'name')->searchable()->preload()
                            ->helperText('พนักงานที่สังกัดไซต์นี้ลงเวลาที่จุดนี้ได้อัตโนมัติ'),
                        TextInput::make('radius_m')->label('รัศมี (เมตร)')->numeric()->required()->default(150)->minValue(30)->maxValue(2000)->live(onBlur: true)
                            ->helperText('ไซต์ก่อสร้างแนะนำ 150–300 ม. (GPS มือถือคลาดเคลื่อน 10–50 ม.)'),
                        TextInput::make('latitude')->label('ละติจูด')->numeric()->required()->minValue(-90)->maxValue(90)->live(onBlur: true),
                        TextInput::make('longitude')->label('ลองจิจูด')->numeric()->required()->minValue(-180)->maxValue(180)->live(onBlur: true),
                        Toggle::make('is_active')->label('เปิดใช้งาน')->default(true)->inline(false),
                        ViewField::make('map')->view('filament.forms.location-map')->columnSpanFull()->dehydrated(false),
                    ]),

                Section::make('ใครลงเวลาที่จุดนี้ได้')
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('allow_all_employees')->label('เปิดให้พนักงานทุกคน')->helperText('เหมาะกับสำนักงานใหญ่ หรือจุดที่ทุกคนแวะได้'),
                        Select::make('departments')->label('หน่วยงานที่ลงเวลาที่จุดนี้ได้')
                            ->relationship('departments', 'name')->multiple()->preload()
                            ->helperText('ทุกคนในหน่วยงานที่เลือก รวมหน่วยงานย่อย เช่น เลือกแผนกพนักงานขับรถ — คนย้ายเข้า/ออกหน่วยงาน สิทธิ์เปลี่ยนตามทันที'),
                        Select::make('sites')->label('ไซต์งานอื่นที่ลงเวลาที่จุดนี้ได้')
                            ->relationship('sites', 'name')->multiple()->preload()
                            ->helperText('ทุกคนที่สังกัดไซต์ที่เลือก (ไซต์ของจุดนี้เองไม่ต้องเลือกซ้ำ)'),
                        Select::make('employees')->label('พนักงานที่ได้รับสิทธิ์เพิ่มรายคน')
                            ->relationship('employees', 'first_name')
                            ->getOptionLabelFromRecordUsing(fn (Employee $record) => "{$record->employee_code} {$record->full_name}")
                            ->searchable(['employee_code', 'first_name', 'last_name', 'nickname'])
                            ->multiple()
                            ->helperText('เช่น โฟร์แมน/วิศวกรที่วิ่งหลายไซต์ — คนที่สังกัดไซต์นี้อยู่แล้วไม่ต้องเพิ่ม'),
                    ]),
            ]);
    }
}
