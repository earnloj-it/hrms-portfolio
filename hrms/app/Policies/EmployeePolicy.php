<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class EmployeePolicy extends ModulePolicy
{
    protected string $module = 'employee';

    // นอกจาก permission แล้ว ต้องอยู่ในขอบเขตข้อมูล (data scope) ของผู้ใช้ด้วย
    public function view(User $user, Model $record): bool
    {
        return parent::view($user, $record) && $this->inScope($user, $record);
    }

    public function update(User $user, Model $record): bool
    {
        return parent::update($user, $record) && $this->inScope($user, $record);
    }

    public function delete(User $user, Model $record): bool
    {
        return parent::delete($user, $record) && $this->inScope($user, $record);
    }

    private function inScope(User $user, Model $record): bool
    {
        return Employee::withTrashed()->visibleTo($user)->whereKey($record->getKey())->exists();
    }
}
