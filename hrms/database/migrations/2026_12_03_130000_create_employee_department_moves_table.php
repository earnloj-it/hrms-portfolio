<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ประวัติการย้ายหน่วยงานของพนักงาน — หน่วยงานโครงการเปลี่ยนทุกปีตามงานที่ย้ายไปทำ
 * บันทึกเองทุกครั้งที่ employees.department_id เปลี่ยน (ดู Employee::booted) ไม่ว่าจะย้ายจากหน้าพนักงาน
 * แก้ในฟอร์ม หรือเส้นดึง LegacyHR ย้ายให้ (source = legacyhr)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_department_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('to_department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->date('effective_date');
            $table->string('source', 20)->default('manual');
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'effective_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_department_moves');
    }
};
