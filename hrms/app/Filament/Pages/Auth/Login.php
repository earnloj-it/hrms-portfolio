<?php

namespace App\Filament\Pages\Auth;

use App\Models\User;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use SensitiveParameter;

/** เข้าสู่ระบบด้วย "รหัสพนักงาน" หรืออีเมล — พนักงานไซต์ส่วนใหญ่ไม่มีอีเมลบริษัท */
class Login extends BaseLogin
{
    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label('รหัสพนักงาน หรือ อีเมล')
            ->required()
            ->autocomplete('username')
            ->autofocus();
    }

    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        return [
            'email' => User::loginEmail((string) $data['email']),
            'password' => $data['password'],
        ];
    }
}
