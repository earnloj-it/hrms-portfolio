<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** ผู้ใช้ให้สแกนซ้ำใช้ 1 นาทีต่อไป (14 ธ.ค. 2569) — ลบแถว 3 นาทีที่ตั้งให้มีผล 1 ม.ค. 2570 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('hr_settings')->where('key', 'dup_window_minutes')->where('effective_from', '2027-01-01')->where('value', '3')->delete();
    }

    public function down(): void
    {
        DB::table('hr_settings')->insert(['key' => 'dup_window_minutes', 'value' => '3', 'effective_from' => '2027-01-01', 'created_at' => now(), 'updated_at' => now()]);
    }
};
