<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ยกเว้นสแกนนิ้วรายคน (นอกเหนือจากฝ่ายบริหารที่ยกเว้นทั้งฝ่าย) — ผู้ใช้กำหนด 3 ธ.ค. 2569:
 * 66011 และ 68012 (หน่วยงาน Foxtrot(ฮาเวน่า)) ไม่ต้องสแกน ตรงกับรายชื่อยกเว้นของรายงาน LINE (HRscan EXCLUDE_EMP_IDS)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->boolean('scan_exempt')->default(false)->after('shift_id');
        });
        DB::table('employees')->whereIn('employee_code', ['66011', '68012'])->update(['scan_exempt' => true]);
    }

    public function down(): void
    {
        Schema::table('employees', fn (Blueprint $table) => $table->dropColumn('scan_exempt'));
    }
};
