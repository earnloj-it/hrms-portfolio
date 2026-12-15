<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ยอดสรุปเวลารายรอบที่ยกมาจากระบบเดิม (LegacyHR › รายงานผลการคำนวณเวลา) — หนึ่งแถวต่อพนักงานต่อรอบเดือน
 * ถ้ารอบไหนมีแถวที่นี่ ระบบใช้ "นาทีสาย" จากแถวนี้แทนการรวมจาก attendance_days (ใช้กับช่วงก่อนย้ายเครื่องสแกนมาระบบนี้)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_cycle_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->date('from_date');
            $table->date('to_date');
            $table->decimal('work_days', 5, 2)->default(0);
            $table->decimal('present_days', 5, 2)->default(0);
            $table->unsignedSmallInteger('late_count')->default(0);
            $table->unsignedInteger('late_minutes')->default(0);
            $table->decimal('absent_days', 6, 3)->default(0);
            $table->string('source', 12)->default('legacyhr');
            $table->timestamps();

            $table->unique(['employee_id', 'year', 'month']);
            $table->index(['year', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_cycle_summaries');
    }
};
