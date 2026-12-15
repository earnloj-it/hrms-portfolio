<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** อุปกรณ์ลงเวลา: ดู/อนุมัติ/ยกเลิก ด้วยสิทธิ์ checkin.manage — ไม่มีสร้าง/แก้/ลบด้วยมือ */
class EmployeeDevicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('checkin.manage');
    }

    public function view(User $user, Model $record): bool
    {
        return $user->can('checkin.manage');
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
