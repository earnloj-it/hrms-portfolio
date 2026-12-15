<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Site;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('บัญชีผู้ใช้')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('employee_id')->label('พนักงาน')
                            ->relationship('employee', 'first_name')
                            ->getOptionLabelFromRecordUsing(fn (Employee $record) => "{$record->employee_code} {$record->full_name}")
                            ->searchable(['employee_code', 'first_name', 'last_name', 'nickname'])
                            ->unique(ignoreRecord: true)
                            ->helperText('1 พนักงาน = 1 บัญชี (เว้นว่างได้สำหรับบัญชีระบบ/IT)'),
                        TextInput::make('name')->label('ชื่อที่แสดง')->required()->maxLength(255),
                        TextInput::make('email')->label('อีเมล (ใช้เข้าสู่ระบบ)')->email()->required()->maxLength(255)->unique(ignoreRecord: true),
                        TextInput::make('password')->label('รหัสผ่าน')->password()->revealable()
                            ->rule(Password::min(10)->mixedCase()->numbers())
                            ->required(fn (string $operation) => $operation === 'create')
                            ->dehydrated(fn (?string $state) => filled($state))
                            ->helperText('เว้นว่าง = ไม่เปลี่ยน'),
                        Toggle::make('is_active')->label('เปิดใช้งาน')->default(true),
                        Toggle::make('must_change_password')->label('บังคับเปลี่ยนรหัสผ่านเมื่อเข้าครั้งถัดไป')->default(true),
                    ]),

                Section::make('สิทธิ์')
                    ->columnSpanFull()
                    ->schema([
                        Select::make('roles')->label('บทบาท')->multiple()->preload()
                            ->relationship(
                                'roles',
                                'label',
                                // มอบได้เฉพาะ role ที่ตัวเองมีสิทธิ์ครบ (super_admin มอบได้ทุก role) — ดู User::canGrant
                                fn (Builder $query) => $query->whereKey(Role::with('permissions')->get()->filter(fn (Role $role) => auth()->user()->canGrant($role))->modelKeys())
                            ),
                        Repeater::make('scopes')->label('ขอบเขตข้อมูลเพิ่มเติม')
                            ->relationship()
                            ->columns(2)
                            ->defaultItems(0)
                            ->addActionLabel('เพิ่มขอบเขต')
                            ->helperText('ให้เห็นข้อมูลพนักงานของแผนก/ไซต์อื่น นอกเหนือจากขอบเขตตามบทบาท')
                            ->schema([
                                Select::make('scope_type')->label('ประเภท')->options(['department' => 'หน่วยงาน', 'site' => 'ไซต์งาน'])
                                    ->required()->live(),
                                Select::make('scope_id')->label('รายการ')->required()->searchable()
                                    ->options(fn (Get $get) => match ($get('scope_type')) {
                                        'department' => Department::orderBy('code')->pluck('name', 'id'),
                                        'site' => Site::orderBy('code')->pluck('name', 'id'),
                                        default => [],
                                    }),
                            ]),
                    ]),
            ]);
    }
}
