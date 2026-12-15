<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * ออกบัญชีให้พนักงาน: 1 พนักงาน = 1 บัญชี, เข้าด้วยรหัสพนักงาน, รหัสผ่านชั่วคราวสุ่ม + บังคับเปลี่ยนเมื่อเข้าครั้งแรก
 * รหัสผ่านชั่วคราวคืนให้ผู้เรียกครั้งเดียว (เขียนไฟล์/แสดงให้ HR) — ในฐานข้อมูลเก็บเฉพาะ hash
 */
class AccountIssuer
{
    // ตัดตัวที่อ่านสับสน (0/O, 1/l/I) — พนักงานต้องพิมพ์จากกระดาษบนมือถือ
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    /** @return array{user: User, password: string}|null null = มีบัญชีอยู่แล้ว */
    public function issue(Employee $employee): ?array
    {
        if ($employee->user()->exists()) {
            return null;
        }

        $password = $this->temporaryPassword();

        $user = DB::transaction(function () use ($employee, $password) {
            $user = User::create([
                'employee_id' => $employee->id,
                'name' => $employee->full_name,
                'email' => User::loginEmail($employee->employee_code),
                'password' => $password,
                'is_active' => true,
                'must_change_password' => true,
            ]);
            $user->assignRole('employee');

            return $user;
        });

        return ['user' => $user, 'password' => $password];
    }

    /** รีเซ็ตรหัสผ่าน (ลืมรหัส) — คืนรหัสชั่วคราวใหม่ */
    public function reset(User $user): string
    {
        $password = $this->temporaryPassword();
        $user->forceFill(['password' => $password, 'must_change_password' => true])->save();

        activity()->performedOn($user)->causedBy(auth()->user())->log('รีเซ็ตรหัสผ่าน');

        return $password;
    }

    private function temporaryPassword(): string
    {
        $max = strlen(self::ALPHABET) - 1;

        return implode('', array_map(fn () => self::ALPHABET[random_int(0, $max)], range(1, 8)));
    }
}
