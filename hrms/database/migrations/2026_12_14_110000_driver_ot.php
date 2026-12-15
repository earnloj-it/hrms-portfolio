<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OT พนักงานขับรถ (ผู้ใช้กำหนด 14 ธ.ค. 2569)
 *   sites.pm_employee_id — PM ของไซต์ อนุมัติ OT เย็นของคนขับที่สแกนครั้งสุดท้ายที่ไซต์นั้น
 *   ot_requests.kind — driver_am = OT เช้าที่ระบบบันทึกจากสแกน (ข้อกำหนด 4.7) · driver_pm = OT เย็นที่ฝ่ายจัดซื้อสั่ง
 *   ot_requests.approver_employee_id — ผู้อนุมัติของ driver_pm ที่ระบบเลือกหลังสแกนออก
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->foreignId('pm_employee_id')->nullable()->constrained('employees')->nullOnDelete();
        });
        Schema::table('ot_requests', function (Blueprint $table) {
            $table->string('kind', 20)->nullable();
            $table->foreignId('approver_employee_id')->nullable()->constrained('employees')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ot_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approver_employee_id');
            $table->dropColumn('kind');
        });
        Schema::table('sites', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pm_employee_id');
        });
    }
};
