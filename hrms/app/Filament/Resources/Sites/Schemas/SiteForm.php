<?php

namespace App\Filament\Resources\Sites\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;

class SiteForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')->label('รหัส')->required()->maxLength(20)->unique(ignoreRecord: true),
                TextInput::make('name')->label('ชื่อสำนักงาน/ไซต์งาน')->required()->maxLength(255),
                Select::make('type')->label('ประเภท')->options(['office' => 'สำนักงาน', 'site' => 'ไซต์งานก่อสร้าง'])
                    ->required()->default('site'),
                Select::make('adms_site')->label('ไซต์เดียวกันในระบบค่าแรงคนงาน (ADMS)')
                    ->options(fn () => DB::table('adms_site_ot')->distinct()->orderBy('site')->pluck('site', 'site'))
                    ->unique(ignoreRecord: true)
                    ->helperText('ใช้เทียบ OT โฟร์แมนกับ OT คนงานในหน้าฝ่ายบริหาร — รายชื่อมาจากข้อมูลที่ดึงจาก ADMS'),
                Toggle::make('is_active')->label('ใช้งาน')->default(true),
            ]);
    }
}
