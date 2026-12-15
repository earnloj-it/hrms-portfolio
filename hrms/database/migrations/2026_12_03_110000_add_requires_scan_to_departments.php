<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "ต้องสแกนนิ้ว" ย้ายมาอยู่ที่หน่วยงาน (ผู้ใช้กำหนด 3 ธ.ค. 2569): ฝ่ายบริหารเป็นฝ่ายเดียวที่ไม่ต้องสแกน
 * ค่า shifts.requires_scan (กะ "ไม่ต้องลงเวลา" ของ LegacyHR เช่น คนขับรถ) ไม่มีผลกับการคิดเวลาแล้ว
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->boolean('requires_scan')->default(true)->after('is_active');
        });
        DB::table('departments')->where('code', 'D001')->where('name', 'ฝ่ายบริหาร')->update(['requires_scan' => false]);
    }

    public function down(): void
    {
        Schema::table('departments', fn (Blueprint $table) => $table->dropColumn('requires_scan'));
    }
};
