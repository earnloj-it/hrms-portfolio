<?php

namespace App\Filament\Resources\LeaveTypes\Schemas;

use App\Models\Employee;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class LeaveTypeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('ประเภทการลา')
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('code')->label('รหัส')->required()->maxLength(10)->unique(ignoreRecord: true),
                        TextInput::make('name')->label('ชื่อประเภทการลา')->required()->maxLength(255)->columnSpan(3),
                        TextInput::make('advance_days')->label('ต้องยื่นล่วงหน้า (วัน)')->numeric()->minValue(0)->default(0),
                        TextInput::make('retro_days')->label('ยื่นย้อนหลังได้ (วัน)')->numeric()->minValue(0)->default(0)
                            ->helperText('มากกว่า 0 = ไม่บังคับยื่นล่วงหน้า'),
                        TextInput::make('max_consecutive_days')->label('ลาติดต่อกันสูงสุด (วัน)')->numeric()->minValue(0)->default(0)
                            ->helperText('0 = ไม่จำกัด'),
                        Select::make('shares_quota_with_id')->label('ใช้โควตาร่วมกับ')
                            ->relationship('sharesQuotaWith', 'name', ignoreRecord: true)
                            ->helperText('เช่น ลากิจฉุกเฉิน ใช้โควตาของ ลากิจ'),
                        Toggle::make('is_paid')->label('ได้รับค่าจ้าง')->default(true)->inline(false),
                        Toggle::make('requires_attachment')->label('บังคับแนบเอกสาร')->inline(false),
                        Toggle::make('is_active')->label('ใช้งาน')->default(true)->inline(false),
                    ]),

                Section::make('เงื่อนไขตามระเบียบบริษัท')
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('block_adjacent_holiday')->label('ห้ามลาติดวันหยุดบริษัท')->inline(false)
                            ->helperText('เทียบกับตารางวันหยุดประจำปี (HR คีย์แทนได้)'),
                        Select::make('use_after_type_id')->label('ต้องใช้สิทธิ์ประเภทนี้หมดก่อน')
                            ->relationship('useAfterType', 'name', ignoreRecord: true)
                            ->helperText('เช่น ลากิจไม่รับค่าจ้าง ใช้หลังลากิจรับค่าจ้างหมด'),
                        TextInput::make('paid_days_limit')->label('บริษัทจ่ายค่าจ้างไม่เกิน (วัน)')->numeric()->minValue(0)
                            ->helperText('ว่าง = ทุกวันที่ลา · เช่น ลาคลอด 60 วัน'),
                        Toggle::make('paid_during_probation')->label('ทดลองงานได้รับค่าจ้าง')->default(true)->inline(false)
                            ->helperText('ปิด = ทดลองงานลาได้แต่ถูกหักค่าจ้าง'),
                        Toggle::make('unlimited_quota')->label('ไม่จำกัดจำนวนวัน')->inline(false)
                            ->helperText('ตามที่แพทย์กำหนด — ไม่ใช้ตารางโควตาด้านล่าง'),
                        Toggle::make('count_calendar_days')->label('นับวันตามปฏิทิน')->inline(false)
                            ->helperText('นับรวมวันหยุด เช่น ลาคลอด'),
                        Toggle::make('counts_for_bonus')->label('นับในเกณฑ์หักโบนัส')->inline(false)
                            ->helperText('วันลารวม 16 วันขึ้นไปมีผลต่อโบนัส'),
                    ]),

                Section::make('โควตาต่อปี ตามประเภทพนักงานและอายุงาน')
                    ->description('ระบบใช้บรรทัดที่อายุงานถึงเกณฑ์สูงสุด · ไม่ตั้งบรรทัดของประเภทพนักงานใด: ลาได้รับค่าจ้าง = ไม่มีสิทธิ์, ลาไม่รับค่าจ้าง = ไม่จำกัด · ถ้าใช้โควตาร่วม ให้ตั้งที่ประเภทหลัก')
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('quota_rules')->hiddenLabel()
                            ->columns(3)
                            ->defaultItems(0)
                            ->addActionLabel('เพิ่มเงื่อนไขโควตา')
                            ->schema([
                                Select::make('employment_type')->label('ประเภทพนักงาน')->options(Employee::TYPES)->required(),
                                TextInput::make('min_months')->label('อายุงานตั้งแต่ (เดือน)')->numeric()->minValue(0)->required()->default(0),
                                TextInput::make('days')->label('สิทธิ์ (วัน/ปี)')->numeric()->minValue(0)->step(0.5)->required(),
                            ]),
                    ]),
            ]);
    }
}
