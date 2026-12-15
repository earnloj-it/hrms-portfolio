<?php

namespace App\Filament\Resources\PayItems\Schemas;

use App\Models\PayItem;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class PayItemForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')->label('รหัส')->required()->maxLength(40)->unique(ignoreRecord: true)
                    ->helperText('คงรหัสเดิมของ LegacyHR (ST00xx) เพื่อเทียบผลคำนวณรายรายการ'),
                TextInput::make('name')->label('ชื่อรายการ')->required()->maxLength(255),
                TextInput::make('name_en')->label('ชื่อ (อังกฤษ)')->maxLength(255),
                Select::make('side')->label('ฝั่ง')->options(PayItem::SIDES)->required(),
                Select::make('calc_type')->label('รูปแบบ')->options(PayItem::CALC_TYPES)->required(),
                Toggle::make('is_taxable')->label('นำไปคิดภาษี')->default(true),
                Toggle::make('is_sso_base')->label('นับเป็นฐานประกันสังคม'),
                Toggle::make('is_active')->label('ใช้งาน')->default(true),
            ]);
    }
}
