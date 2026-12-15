<?php

namespace App\Filament\Resources\Devices\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class DeviceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('sn')->label('Serial Number')->required()->maxLength(50)->unique(ignoreRecord: true)
                    ->helperText('ดูได้ที่เครื่อง: Menu → System Info → Device Info — เฉพาะ SN ที่ลงทะเบียนเท่านั้นที่ส่งข้อมูลเข้าระบบได้'),
                TextInput::make('name')->label('ชื่อเครื่อง')->required()->maxLength(255),
                Select::make('site_id')->label('สำนักงาน/ไซต์งาน')->relationship('site', 'name')->searchable()->preload(),
                TextInput::make('location')->label('ตำแหน่งติดตั้ง')->maxLength(255),
                Toggle::make('is_active')->label('เปิดรับข้อมูล')->default(true),
            ]);
    }
}
