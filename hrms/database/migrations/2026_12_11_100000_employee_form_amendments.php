<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ข้อกำหนด 3.7 / 9.5: คำขอแก้ไขข้อมูลที่ตรวจแล้ว — verified_data = ค่าที่ HR ยืนยันล่าสุด (data = ค่าที่พนักงานขอแก้)
 * history = คู่สมรสเดิม · confirmed_at = พนักงานยืนยันว่าข้อมูลยังถูกต้องในรอบเดือนมกราคม
 * employees.documents = ใบสมัครหรือเอกสารกระดาษเดิมที่ HR สแกนแนบเข้าแฟ้ม
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_forms', function (Blueprint $table) {
            $table->text('verified_data')->nullable()->after('data');   // encrypted:array
            $table->text('history')->nullable()->after('verified_data'); // encrypted:array
            $table->timestamp('confirmed_at')->nullable()->after('verified_at');
        });
        Schema::table('employees', fn (Blueprint $table) => $table->json('documents')->nullable());
    }

    public function down(): void
    {
        Schema::table('employee_forms', fn (Blueprint $table) => $table->dropColumn(['verified_data', 'history', 'confirmed_at']));
        Schema::table('employees', fn (Blueprint $table) => $table->dropColumn('documents'));
    }
};
