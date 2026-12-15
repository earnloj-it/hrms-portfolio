<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** ใบลา/OT/ปรับเวลา (OtRequestPolicy, TimeAdjustmentPolicy สืบทอดจากไฟล์นี้): เห็นตามขอบเขตข้อมูล, แก้ได้เฉพาะของตัวเองขณะรออนุมัติ (หรือ HR), ไม่มีการลบ — ใช้ยกเลิกแทน */
class LeaveRequestPolicy
{
    protected const MODULE = 'leave';

    public function viewAny(User $user): bool
    {
        return $user->can(static::MODULE.'.view');
    }

    public function view(User $user, Model $record): bool
    {
        return $user->can(static::MODULE.'.view')
            && Employee::withTrashed()->visibleTo($user)->whereKey($record->employee_id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->can(static::MODULE.'.create') && ($user->employee_id || $user->can(static::MODULE.'.manage'));
    }

    public function update(User $user, Model $record): bool
    {
        return $record->isPending() && ! $record->isManagedElsewhere()
            && ($user->can(static::MODULE.'.manage') || ($user->can(static::MODULE.'.create') && $user->employee_id === $record->employee_id));
    }

    public function delete(User $user, Model $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
