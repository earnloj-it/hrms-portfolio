<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ภาพรวมการสแกนนิ้วประจำวันที่ HRscan (เครื่อง IT) ดึงจาก LegacyHR ทุกเช้า 09:15 แล้วส่งเข้ามา
 * — ใช้เป็นข้อมูลของ dashboard ระหว่างที่เครื่องสแกนยังชี้ไป LegacyHR (ก่อนเริ่มใช้ระบบนี้จริงปี 2027)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_scan_reports', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->dateTime('reported_at');
            $table->boolean('is_backfill')->default(false);   // ส่งย้อนหลัง = ข้อมูลสแกนทั้งวัน ไม่ใช่ ณ 09:15
            $table->string('late_cutoff', 5)->nullable();
            $table->unsignedSmallInteger('total_active')->nullable();
            $table->unsignedSmallInteger('expected')->nullable();    // ต้องเข้างานวันนี้
            $table->unsignedSmallInteger('off_day')->nullable();     // หยุดประจำ
            $table->unsignedSmallInteger('excluded')->nullable();    // ไม่ต้องสแกน (ผู้บริหาร ฯลฯ)
            $table->unsignedSmallInteger('scanned')->default(0);     // มาแล้ว (รวมสาย)
            $table->unsignedSmallInteger('late')->default(0);
            $table->unsignedSmallInteger('on_leave')->nullable();    // null = HRscan ดึงข้อมูลลาไม่ได้
            $table->unsignedSmallInteger('absent')->nullable();      // null = HRscan คำนวณขาดงานไม่ได้
            $table->string('fallback', 60)->nullable();              // เหตุที่ HRscan ต้องเดาวันทำงาน (ดู absent.js)
            $table->string('source', 20)->default('hrscan');
            $table->timestamps();
        });

        Schema::create('daily_scan_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_scan_report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('employee_code', 20);
            $table->string('full_name');
            $table->string('department')->nullable();   // ชื่อแผนกตาม LegacyHR
            $table->string('status', 10);               // ontime | late | leave | absent
            $table->string('first_scan', 5)->nullable(); // HH:MM
            $table->string('leave_type')->nullable();
            $table->index(['daily_scan_report_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_scan_entries');
        Schema::dropIfExists('daily_scan_reports');
    }
};
