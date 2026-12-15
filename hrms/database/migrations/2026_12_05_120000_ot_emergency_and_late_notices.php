<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OT ฉุกเฉิน (ข้อกำหนด 4.5): หัวหน้างานสร้างคำขอให้ → สถานะ consent จนพนักงานกดยินยอมใน LINE
 * แจ้งมาสาย (ข้อกำหนด 5.1): เก็บเวลาที่แจ้งไว้เป็นหลักฐาน วันละ 1 ครั้ง
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ot_requests', function (Blueprint $table) {
            $table->foreignId('requested_by_employee_id')->nullable()->constrained('employees')->nullOnDelete();
        });
        Schema::create('late_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->time('expected_time');
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'work_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('late_notices');
        Schema::table('ot_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('requested_by_employee_id');
        });
    }
};
