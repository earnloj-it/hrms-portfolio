<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** หน้าการสแกน (ข้อมูลดิบ) ดึงทีละวันทุกครั้งที่เปิด — index เดิมขึ้นต้นด้วย device_sn / pin จึงใช้กับช่วงวันที่อย่างเดียวไม่ได้ */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_punches', fn (Blueprint $table) => $table->index('punched_at'));
    }

    public function down(): void
    {
        Schema::table('attendance_punches', fn (Blueprint $table) => $table->dropIndex(['punched_at']));
    }
};
