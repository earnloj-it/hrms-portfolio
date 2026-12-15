<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * เส้นดึงข้อมูลจาก LegacyHR รายวัน (docs/legacyhr-bridge.md) — ใช้จนกว่าจะเริ่มใช้ระบบนี้จริง แล้วตัดทิ้งทั้งเส้น
 *  - work_schedule_days: วันทำงาน/วันหยุดรายคนรายวัน (พนักงานไซต์หยุดหมุนเวียน) — เป็นตารางของระบบเอง ใช้ต่อได้หลังตัดเส้น
 *  - leave_requests.source_ref: เลขที่เอกสารลาใน LegacyHR
 *  - legacyhr_sync_runs: บันทึกผลการดึงแต่ละรอบ
 *  - เลิกใช้ daily_scan_*: dashboard อ่านจากสแกนจริงในระบบแทน (เส้นเดียวกันทั้งหมด)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('daily_scan_entries');
        Schema::dropIfExists('daily_scan_reports');

        Schema::create('work_schedule_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('kind', 10);              // work | off | holiday
            $table->string('shift_code', 20)->nullable(); // รหัสกะที่ระบุมา (อ้างอิงเท่านั้น — กะที่ใช้จริงอยู่ที่พนักงาน)
            $table->string('source', 12)->nullable(); // legacyhr | null = ตั้งในระบบนี้
            $table->unique(['employee_id', 'date']);
            $table->index('date');
        });

        Schema::table('leave_requests', function (Blueprint $table) {
            $table->string('source_ref', 40)->nullable()->after('source');
            $table->index('source_ref');
        });

        Schema::create('legacyhr_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->string('part', 20);
            $table->date('from_date')->nullable();
            $table->date('to_date')->nullable();
            $table->boolean('ok');
            $table->json('counts')->nullable();
            $table->text('message')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['part', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacyhr_sync_runs');
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropIndex(['source_ref']);
            $table->dropColumn('source_ref');
        });
        Schema::dropIfExists('work_schedule_days');
    }
};
