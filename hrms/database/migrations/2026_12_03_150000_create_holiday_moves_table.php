<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ย้ายวันหยุดรายคน: คนที่เลือกมาทำงานในวันหยุดเดิม (from_date) แล้วหยุดวันใหม่ (to_date) แทน
 * ตัวตารางงานจริงอยู่ที่ work_schedule_days (source ว่าง = ตั้งในระบบนี้) — ตารางนี้เก็บว่า "ใครย้ายอะไรไปไหน" ไว้แสดงและยกเลิก
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('holiday_moves', function (Blueprint $table) {
            $table->id();
            $table->date('from_date');
            $table->date('to_date');
            $table->string('note', 200)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('from_date');
            $table->index('to_date');
        });

        Schema::create('holiday_move_employee', function (Blueprint $table) {
            $table->foreignId('holiday_move_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->primary(['holiday_move_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holiday_move_employee');
        Schema::dropIfExists('holiday_moves');
    }
};
