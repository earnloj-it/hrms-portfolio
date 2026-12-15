<?php

namespace App\Filament\Resources\Employees\Schemas;

use App\Models\Employee;
use App\Models\Holiday;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class EmployeeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([self::personal(), self::job()]);
    }

    /** หมวด "ข้อมูลพนักงาน" (ข้อมูลส่วนตัว) */
    public static function personal(): Section
    {
        return
                Section::make('ข้อมูลพนักงาน')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('employee_code')->label('รหัสพนักงาน')->required()->maxLength(20)->unique(ignoreRecord: true),
                        TextInput::make('scan_pin')->label('รหัสบนเครื่องสแกน (PIN)')->numeric()->maxLength(24)->unique(ignoreRecord: true)
                            ->helperText('ต้องตรงกับ User ID บนเครื่อง ZKTeco'),
                        Select::make('gender')->label('เพศ')->options(['male' => 'ชาย', 'female' => 'หญิง']),
                        TextInput::make('prefix')->label('คำนำหน้า')->maxLength(20),
                        TextInput::make('first_name')->label('ชื่อ')->required()->maxLength(100),
                        TextInput::make('last_name')->label('นามสกุล')->maxLength(100),
                        TextInput::make('nickname')->label('ชื่อเล่น')->maxLength(80),
                        TextInput::make('name_en')->label('ชื่อ-สกุล (อังกฤษ)')->maxLength(150)->columnSpan(2),
                        DatePicker::make('birth_date')->label('วันเกิด')->native(false)->displayFormat('d/m/Y'),
                        TextInput::make('phone')->label('โทรศัพท์')->tel()->maxLength(30),
                        TextInput::make('email')->label('อีเมล')->email()->maxLength(255),
                        TextInput::make('national_id')->label('เลขบัตรประชาชน')->maxLength(13)
                            ->visible(fn () => auth()->user()->can('employee.view_sensitive'))
                            ->helperText('เก็บแบบเข้ารหัส'),
                        FileUpload::make('photo_path')->label('รูปถ่าย')->image()->disk('local')->directory('employee-photos')
                            ->maxSize(2048)->columnSpan(2),
                        // ข้อกำหนด 3.7: ใบสมัครหรือเอกสารกระดาษเดิมที่พบภายหลัง HR สแกนแนบเข้าแฟ้ม
                        FileUpload::make('documents')->label('เอกสารสแกน (ใบสมัคร / เอกสารกระดาษเดิม)')->multiple()->disk('local')->directory('employee-documents')
                            ->acceptedFileTypes(['application/pdf', 'image/*'])->maxSize(10240)->downloadable()
                            ->getUploadedFileNameForStorageUsing(fn ($file) => now()->format('Ymd-His-').Str::random(4).'-'.$file->getClientOriginalName())
                            ->visible(fn () => auth()->user()->can('employee.view_sensitive'))->columnSpanFull(),
                    ]);
    }

    /** หมวด "ตำแหน่งงาน" (หน่วยงาน ตำแหน่ง กะ สถานะ วันเริ่มงาน เพดาน OT ประกันสังคม) */
    public static function job(): Section
    {
        return
                Section::make('ตำแหน่งงาน')
                    ->id('job')->extraAttributes(['style' => 'scroll-margin-top: 5rem'])
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('department_id')->label('หน่วยงาน')->relationship('department', 'name')->searchable()->preload(),
                        Select::make('position_id')->label('ตำแหน่ง')->relationship('position', 'name')->searchable()->preload(),
                        Select::make('site_id')->label('สำนักงาน/ไซต์งาน')->relationship('site', 'name')->searchable()->preload()
                            ->helperText('ตามหน่วยงาน · ตั้งไซต์อื่นได้โดยยังสังกัดหน่วยงานเดิม (ลา/OT ยังตามสายของหน่วยงาน)'),
                        Select::make('shift_id')->label('กะการทำงาน')->relationship('shift', 'name')->preload()
                            ->placeholder('ใช้กะเริ่มต้นของบริษัท'),
                        Select::make('holiday_calendar')->label('ปฏิทินวันหยุด')->options(Holiday::CALENDARS)->required()->default('office')->selectablePlaceholder(false)
                            ->helperText('ย้ายระหว่างสำนักงานกับไซต์งาน: เปลี่ยนตั้งแต่ต้นเดือนถัดไป'),
                        Toggle::make('scan_exempt')->label('ไม่ต้องสแกนนิ้ว (ยกเว้นรายคน)')->inline(false)
                            ->helperText('ฝ่ายบริหารได้รับยกเว้นทั้งฝ่ายอยู่แล้ว · เปิดเฉพาะคนนอกฝ่ายบริหารที่บริษัทอนุญาต — วันทำงานนับว่ามาปกติ ไม่คิดสาย/ขาด'),
                        Select::make('manager_id')->label('ผู้บังคับบัญชา')
                            ->relationship('manager', 'first_name', ignoreRecord: true)
                            ->getOptionLabelFromRecordUsing(fn (Employee $record) => "{$record->employee_code} {$record->full_name}")
                            ->searchable(['employee_code', 'first_name', 'last_name', 'nickname'])
                            ->helperText(fn (?Employee $record) => 'เว้นว่าง = ใช้ตามหน่วยงาน'.($record?->hasOwnLine() ? ' · ตอนนี้เป็นข้อยกเว้นรายคน (ต่างจากหน่วยงาน)' : '')),
                        Select::make('director_id')->label('กรรมการที่กำกับสายงาน')
                            ->relationship('director', 'first_name', ignoreRecord: true)
                            ->getOptionLabelFromRecordUsing(fn (Employee $record) => "{$record->employee_code} {$record->full_name}")
                            ->searchable(['employee_code', 'first_name', 'last_name', 'nickname'])
                            ->helperText('อนุมัติลำดับ 2 ของลากิจ/พักร้อน · เว้นว่าง = ใช้ตามหน่วยงาน (หน่วยงานไม่ได้ตั้ง = ฝ่ายบุคคลอนุมัติแทน)'),
                        Select::make('employment_type')->label('ประเภทพนักงาน')->options(Employee::TYPES)->required()->default('monthly'),
                        Select::make('status')->label('สถานะ')->options(Employee::STATUSES)->required()->default('active'),
                        DatePicker::make('start_date')->label('วันเริ่มงาน')->native(false)->displayFormat('d/m/Y'),
                        DatePicker::make('probation_end_date')->label('วันผ่านทดลองงาน')->native(false)->displayFormat('d/m/Y'),
                        DatePicker::make('end_date')->label('วันพ้นสภาพ')->native(false)->displayFormat('d/m/Y'),
                        Select::make('ot_cap_group')->label('กลุ่มเพดาน OT')->options(Employee::OT_CAP_GROUPS)->required()->default('general')
                            ->helperText('เงินเดือน + OT ไม่เกินเพดานของกลุ่ม (ตัวเลขอยู่ที่หน้า กฎบริษัท)'),
                        TextInput::make('ot_cap_amount')->label('เพดาน OT เฉพาะคน (บาท/เดือน)')->numeric()->minValue(0)
                            ->helperText('ว่าง = ใช้เพดานของกลุ่ม · ใส่ตัวเลข = จ่าย OT ไม่เกินจำนวนนี้'),
                    ]);
    }
}
