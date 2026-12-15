<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ปรับฐานข้อมูลตามข้อกำหนดระบบงานบุคคล (HR Workflow Specification):
 *  - 3.4 อนุมัติ 2 ลำดับ: ใบลา/คำขอปรับเวลาเก็บผู้อนุมัติลำดับ 1 แยกจากผู้ตัดสินสุดท้าย + กรรมการที่กำกับสายงานของพนักงาน
 *  - 3.6 กฎแบบมีวันที่มีผล: hr_settings คีย์เดียวมีได้หลายแถว แถวที่วันที่มีผลล่าสุดไม่เกินวันที่คำนวณคือค่าที่ใช้
 *  - 3.5 รหัสเหตุผลการลากิจ: สาเหตุ / ผู้เกี่ยวข้อง / คู่ที่อนุญาต (รายการจริงมาจากเอกสารเกณฑ์การลากิจ — ยังไม่ใส่ข้อมูล)
 * จุดสแกนของกะใช้คอลัมน์เดิมของ shifts (เข้า/พัก/กลับ/เลิก) — ดู Shift::scanPoints()
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->foreignId('approved1_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved1_at')->nullable();
        });
        Schema::table('time_adjustments', function (Blueprint $table) {
            $table->foreignId('approved1_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved1_at')->nullable();
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('director_id')->nullable()->constrained('employees')->nullOnDelete();
        });

        Schema::table('hr_settings', function (Blueprint $table) {
            $table->dropUnique(['key']);
            $table->date('effective_from')->default('2000-01-01'); // 2000-01-01 = มีผลตั้งแต่ต้น
            $table->unique(['key', 'effective_from']);
        });

        Schema::create('leave_reasons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();              // K.. ลากิจ, F.. , E.. ลากิจฉุกเฉิน
            $table->string('name');
            $table->string('evidence')->nullable();            // ประเภทหลักฐานที่ต้องแนบ
            $table->decimal('max_days', 4, 1)->nullable();     // จำนวนวันสูงสุดต่อครั้ง
            $table->boolean('is_regulation')->default(true);   // ตามข้อบังคับ / เพิ่มเติม
            $table->date('effective_from')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('leave_relatives', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();              // P..
            $table->string('name');
            $table->date('effective_from')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('leave_reason_relative', function (Blueprint $table) {
            $table->foreignId('leave_reason_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_relative_id')->constrained()->cascadeOnDelete();
            $table->primary(['leave_reason_id', 'leave_relative_id']);
        });
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->foreignId('leave_reason_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('leave_relative_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('leave_reason_id');
            $table->dropConstrainedForeignId('leave_relative_id');
            $table->dropConstrainedForeignId('approved1_by');
            $table->dropColumn('approved1_at');
        });
        Schema::dropIfExists('leave_reason_relative');
        Schema::dropIfExists('leave_relatives');
        Schema::dropIfExists('leave_reasons');

        // ย้อนกลับได้เมื่อแต่ละคีย์เหลือแถวเดียว (ลบแถวที่มีวันที่มีผลออกก่อน)
        Schema::table('hr_settings', function (Blueprint $table) {
            $table->dropUnique(['key', 'effective_from']);
            $table->dropColumn('effective_from');
            $table->unique('key');
        });
        Schema::table('employees', fn (Blueprint $table) => $table->dropConstrainedForeignId('director_id'));
        Schema::table('time_adjustments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved1_by');
            $table->dropColumn('approved1_at');
        });
    }
};
