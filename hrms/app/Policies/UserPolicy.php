<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class UserPolicy extends ModulePolicy
{
    protected string $module = 'user';

    // ลบตัวเองไม่ได้ และแก้ได้เฉพาะบัญชีที่ทุก role ตัวเองมอบได้ (แก้อีเมล/รหัสผ่านของบัญชีสิทธิ์สูงกว่า = ยึดบัญชี)
    public function update(User $user, Model $record): bool
    {
        return parent::update($user, $record) && $record->roles->every(fn ($role) => $user->canGrant($role));
    }

    public function delete(User $user, Model $record): bool
    {
        return parent::delete($user, $record) && ! $record->is($user) && ! $record->hasRole('super_admin');
    }
}
