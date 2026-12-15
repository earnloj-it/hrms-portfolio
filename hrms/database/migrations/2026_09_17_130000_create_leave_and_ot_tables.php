<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();              // รหัสอ้างอิงเดิมของ LegacyHR (01, 02, …)
            $table->string('name');
            $table->boolean('is_paid')->default(true);         // false = หักค่าจ้าง 1 เท่า/วัน
            $table->unsignedSmallInteger('advance_days')->default(0);   // ต้องยื่นล่วงหน้าอย่างน้อยกี่วัน
            $table->unsignedSmallInteger('retro_days')->default(0);     // ยื่นย้อนหลังได้ไม่เกินกี่วัน (>0 = ไม่บังคับล่วงหน้า)
            $table->unsignedSmallInteger('max_consecutive_days')->default(0); // 0 = ไม่จำกัด
            $table->boolean('requires_attachment')->default(false);
            // โควตาตามประเภทพนักงาน+อายุงาน: [{"employment_type":"monthly","min_months":12,"days":6}, …]
            // ไม่มี rule ของประเภทพนักงานนั้น: ลาได้รับค่าจ้าง = ไม่มีสิทธิ์ | ลาไม่รับค่าจ้าง = ไม่จำกัด
            $table->json('quota_rules')->nullable();
            // ใช้โควตาร่วมกัน เช่น ลากิจ (01) + ลากิจฉุกเฉิน (10)
            $table->foreignId('shares_quota_with_id')->nullable()->constrained('leave_types')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('day_part', 4)->default('full');    // full | am | pm (ครึ่งวันได้เฉพาะลาวันเดียว)
            $table->decimal('days', 5, 1);                      // นับเฉพาะวันทำงานตามกะ ไม่รวมวันหยุด
            $table->text('reason')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('status', 10)->default('pending');  // pending | approved | rejected | cancelled
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'start_date', 'end_date']);
            $table->index('status');
        });

        Schema::create('ot_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->decimal('rate', 3, 1);                      // 1.0 | 1.5 | 2.0 | 3.0
            $table->unsignedSmallInteger('requested_minutes');
            $table->unsignedSmallInteger('actual_minutes')->nullable(); // ช่วงที่ขอ ∩ เวลาสแกนจริง (AttendanceProcessor เติม)
            $table->text('reason')->nullable();
            $table->string('status', 10)->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'work_date']);
            $table->index('status');
        });

        Schema::table('attendance_days', function (Blueprint $table) {
            $table->decimal('leave_days', 3, 1)->default(0)->after('absent_days');
            $table->foreignId('leave_type_id')->nullable()->after('leave_days')->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('ot_minutes')->default(0)->after('leave_type_id');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_days', function (Blueprint $table) {
            $table->dropConstrainedForeignId('leave_type_id');
            $table->dropColumn(['leave_days', 'ot_minutes']);
        });
        Schema::dropIfExists('ot_requests');
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('leave_types');
    }
};
