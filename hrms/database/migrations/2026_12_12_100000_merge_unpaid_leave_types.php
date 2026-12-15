<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * รวม ลากิจไม่รับค่าจ้าง (02) + ลากิจฉุกเฉินไม่รับค่าจ้าง (12) เป็น "ลาไม่รับค่าจ้าง" หมวดเดียว ยื่นล่วงหน้า 1 วัน (คำสั่ง 12 ธ.ค. 2026)
 * 12 ปิดใช้งาน ไม่ลบ: ใบลาเก่าและข้อมูลที่ดึงจาก LegacyHR ยังอ้างรหัสนี้
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('leave_types')->where('code', '02')->update(['name' => 'ลาไม่รับค่าจ้าง', 'advance_days' => 1, 'retro_days' => 0]);
        DB::table('leave_types')->where('code', '12')->update(['is_active' => false]);
    }

    public function down(): void
    {
        DB::table('leave_types')->where('code', '02')->update(['name' => 'ลากิจไม่ได้รับค่าจ้าง', 'advance_days' => 3]);
        DB::table('leave_types')->where('code', '12')->update(['is_active' => true]);
    }
};
