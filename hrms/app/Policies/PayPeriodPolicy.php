<?php

namespace App\Policies;

/** งวด: ดูได้ตามสิทธิ์ period.view — ล็อก/ปลดล็อกผ่านปุ่ม (period.manage) ไม่มีการสร้าง/แก้/ลบด้วยมือ */
class PayPeriodPolicy extends AttendanceDayPolicy
{
    protected const PERMISSION = 'period.view';
}
