<?php

namespace App\Filament\Resources\Positions\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class PositionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->label('ชื่อตำแหน่ง')->required()->maxLength(255),
                TextInput::make('level')->label('ระดับ')->numeric()->default(0)->minValue(0)
                    ->helperText('เลขมาก = อาวุโสกว่า (ใช้เรียงลำดับ)'),
                Toggle::make('is_active')->label('ใช้งาน')->default(true),
            ]);
    }
}
