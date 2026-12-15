<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // โครงสร้างแบบ LegacyHR: "หน่วยงาน" (D001…) ระดับเดียว — ฝ่ายสำนักงาน กับ ฝ่ายก่อสร้างโครงการ (= ไซต์งาน)
        Schema::table('departments', function (Blueprint $table) {
            $table->string('type', 10)->default('office')->after('name'); // office | project
            $table->foreignId('site_id')->nullable()->after('type')->constrained()->nullOnDelete(); // ที่ตั้งหลักของหน่วยงาน
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->foreignId('site_id')->nullable()->after('location')->constrained()->nullOnDelete();
        });

        // คำขอปรับเวลา (ลืมสแกน/เครื่องเสีย/ออกไซต์) — อนุมัติแล้วกลายเป็น punch แบบ manual ไม่แตะข้อมูลดิบจากเครื่อง
        Schema::create('time_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->time('punch_time');
            $table->string('direction', 3);                 // in | out (เพื่อการอ่าน — ตัวประมวลผลดูจากลำดับเวลา)
            $table->text('reason');
            $table->string('status', 10)->default('pending');
            $table->foreignId('attendance_punch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'work_date']);
            $table->index('status');
        });

        // งวดเวลา/เงินเดือน: 1 – สิ้นเดือน (ตาม LegacyHR) — ล็อกแล้วแก้เวลา/ลา/OT ในงวดไม่ได้
        Schema::create('pay_periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 10)->default('open'); // open | locked
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();

            $table->unique(['year', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_periods');
        Schema::dropIfExists('time_adjustments');
        Schema::table('devices', fn (Blueprint $table) => $table->dropConstrainedForeignId('site_id'));
        Schema::table('departments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('site_id');
            $table->dropColumn('type');
        });
    }
};
