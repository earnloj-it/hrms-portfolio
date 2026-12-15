<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * รองรับประวัติย้อนหลังจาก LegacyHR:
 *  - LegacyHR บันทึกการลาเป็นเศษของวัน (ลา 1 ชม. = 0.125 วัน) → เพิ่มทศนิยมของจำนวนวันลา
 *  - leave_requests.source: 'legacyhr' = นำเข้าจากประวัติ (นำเข้าซ้ำได้โดยลบชุดเดิมก่อน) | null = ยื่นในระบบนี้
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->decimal('days', 6, 3)->change();
            $table->string('source', 12)->nullable()->after('created_by');
            $table->index(['source', 'start_date']);
        });
        Schema::table('attendance_days', function (Blueprint $table) {
            $table->decimal('leave_days', 5, 3)->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('attendance_days', function (Blueprint $table) {
            $table->decimal('leave_days', 3, 1)->default(0)->change();
        });
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropIndex(['source', 'start_date']);
            $table->dropColumn('source');
            $table->decimal('days', 5, 1)->change();
        });
    }
};
