<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ผู้ใช้ตัดสินใจ 5 ธ.ค. 2569: ไม่ขอความยินยอมข้อมูลชีวภาพใน LIFF — เหลือแค่รับทราบประกาศความเป็นส่วนตัว */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pdpa_consents', fn (Blueprint $table) => $table->dropColumn('biometric'));
    }

    public function down(): void
    {
        Schema::table('pdpa_consents', fn (Blueprint $table) => $table->string('biometric', 6)->default('none')->after('notice_version'));
    }
};
