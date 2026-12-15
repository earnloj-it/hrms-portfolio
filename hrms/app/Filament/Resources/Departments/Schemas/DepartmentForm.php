<?php

namespace App\Filament\Resources\Departments\Schemas;

use App\Models\Department;
use App\Models\Employee;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class DepartmentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')->label('รหัสหน่วยงาน')->helperText('ใช้รหัสเดียวกับ LegacyHR เช่น D012')->required()->maxLength(20)->unique(ignoreRecord: true),
                TextInput::make('name')->label('ชื่อหน่วยงาน')->required()->maxLength(255),
                Select::make('type')->label('ประเภท')->options(Department::TYPES)->required()->default('office'),
                Select::make('site_id')->label('ที่ตั้ง/ไซต์งานหลัก')->relationship('site', 'name')->searchable()->preload()
                    ->helperText('พนักงานของหน่วยงานนี้ประจำไซต์นี้ เว้นคนที่ตั้งไซต์อื่นไว้รายคน (ใช้กับขอบเขตข้อมูลและจุดลงเวลา)'),
                Select::make('head_employee_id')->label('หัวหน้าหน่วยงาน / PM')->relationship('head', 'first_name')
                    ->getOptionLabelFromRecordUsing(fn (Employee $record) => "{$record->employee_code} {$record->full_name}")
                    ->searchable(['employee_code', 'first_name', 'last_name', 'nickname'])
                    ->helperText('อนุมัติลำดับ 1 ของลาและ OT ของทุกคนในหน่วยงาน · เปลี่ยนแล้วคนที่ใช้ตามหน่วยงานเปลี่ยนตามทันที (ข้อยกเว้นรายคนคงเดิม) · หน่วยงานโครงการ: เป็น PM ของไซต์ด้วย'),
                Select::make('director_employee_id')->label('กรรมการที่กำกับ')->relationship('director', 'first_name')
                    ->getOptionLabelFromRecordUsing(fn (Employee $record) => "{$record->employee_code} {$record->full_name}")
                    ->searchable(['employee_code', 'first_name', 'last_name', 'nickname'])
                    ->helperText('อนุมัติลำดับ 2 ของลากิจ/พักร้อน และลำดับ 1 ของหัวหน้าหน่วยงาน'),
                Select::make('parent_id')->label('สังกัดภายใต้')
                    ->relationship('parent', 'name', ignoreRecord: true)->searchable()->preload(),
                Toggle::make('requires_scan')->label('ต้องสแกนนิ้ว')->default(true)
                    ->helperText('ปิด = พนักงานในหน่วยงานนี้ไม่ต้องสแกน วันทำงานนับว่ามาปกติ ไม่คิดสาย/ขาด (บริษัทกำหนดให้ปิดเฉพาะฝ่ายบริหาร)'),
                Toggle::make('is_active')->label('ใช้งาน')->default(true),
            ]);
    }
}
