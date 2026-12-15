<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // สาเหตุที่ต้องแนบหลักฐานตอนยื่นเท่านั้น (เช่น K08 ปฐมนิเทศ) — ไม่มีแนบภายหลัง
        Schema::table('leave_reasons', fn (Blueprint $table) => $table->boolean('requires_attachment')->default(false));
        DB::table('leave_reasons')->where('code', 'K08')->update(['requires_attachment' => true]);
        // ตัด "ลาป่วยไม่ได้รับค่าจ้าง" ออกจากรายการที่เลือกได้ (ใบเก่ายังอยู่)
        DB::table('leave_types')->where('code', '07')->update(['is_active' => false]);
    }

    public function down(): void
    {
        DB::table('leave_types')->where('code', '07')->update(['is_active' => true]);
        Schema::table('leave_reasons', fn (Blueprint $table) => $table->dropColumn('requires_attachment'));
    }
};
