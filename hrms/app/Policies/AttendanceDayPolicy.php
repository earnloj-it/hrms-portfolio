<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** อ่านอย่างเดียว — ขอบเขตข้อมูลกรองที่ query ของ resource (AttendancePunchPolicy, PayPeriodPolicy สืบทอดจากไฟล์นี้) */
class AttendanceDayPolicy
{
    protected const PERMISSION = 'attendance.view';

    public function viewAny(User $user): bool
    {
        return $user->can(static::PERMISSION);
    }

    public function view(User $user, Model $record): bool
    {
        return $user->can(static::PERMISSION);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Model $record): bool
    {
        return false;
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
