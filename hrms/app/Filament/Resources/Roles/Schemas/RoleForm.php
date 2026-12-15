<?php

namespace App\Filament\Resources\Roles\Schemas;

use App\Support\DataScope;
use Database\Seeders\RolePermissionSeeder;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Spatie\Permission\Models\Permission;

class RoleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('บทบาท')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('label')->label('ชื่อบทบาท')->required()->maxLength(255),
                        TextInput::make('name')->label('รหัส (อังกฤษ)')->required()->alphaDash()->maxLength(100)->unique(ignoreRecord: true)
                            ->disabledOn('edit'),
                        Select::make('data_scope')->label('ขอบเขตข้อมูลพนักงานที่มองเห็น')->options(DataScope::LABELS)
                            ->required()->default(DataScope::SELF),
                    ]),

                Section::make('สิทธิ์การใช้งาน')
                    ->columnSpanFull()
                    ->schema([
                        CheckboxList::make('permissions')->hiddenLabel()
                            ->relationship('permissions', 'name')
                            ->getOptionLabelFromRecordUsing(
                                fn (Permission $record) => RolePermissionSeeder::allPermissions()[$record->name] ?? $record->name
                            )
                            ->columns(4)
                            ->bulkToggleable(),
                    ]),
            ]);
    }
}
