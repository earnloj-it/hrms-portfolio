<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Policy กลาง: สิทธิ์ = permission "{module}.{action}" (ดู database/seeders/RolePermissionSeeder)
 * Filament เรียก policy เหล่านี้อัตโนมัติเพื่อซ่อนเมนู/ปุ่ม
 */
abstract class ModulePolicy
{
    protected string $module;

    public function viewAny(User $user): bool
    {
        return $user->can("{$this->module}.view");
    }

    public function view(User $user, Model $record): bool
    {
        return $user->can("{$this->module}.view");
    }

    public function create(User $user): bool
    {
        return $user->can("{$this->module}.create");
    }

    public function update(User $user, Model $record): bool
    {
        return $user->can("{$this->module}.update");
    }

    public function delete(User $user, Model $record): bool
    {
        return $user->can("{$this->module}.delete");
    }

    public function deleteAny(User $user): bool
    {
        return $user->can("{$this->module}.delete");
    }

    public function restore(User $user, Model $record): bool
    {
        return $user->can("{$this->module}.delete");
    }

    public function forceDelete(User $user, Model $record): bool
    {
        return false;
    }
}
