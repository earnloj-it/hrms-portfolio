<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** คำขอกู้สวัสดิการ — เว็บอ่านอย่างเดียว (ยื่น/ค้ำทำใน LINE) · หัวหน้าเห็นเฉพาะทีมตาม visibleTo */
class LoanRequestPolicy extends AttendanceDayPolicy
{
    protected const PERMISSION = 'employee.view';

    public function view(User $user, Model $record): bool
    {
        return $this->viewAny($user);
    }
}
