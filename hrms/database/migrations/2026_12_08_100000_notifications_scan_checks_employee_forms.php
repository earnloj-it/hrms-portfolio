<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ข้อกำหนด 8 (M5): hr_notifications = คิวขาออกถึง n8n (HR-NOTIFY) + บันทึกเวลาส่ง ผลการส่ง เวลาที่ผู้รับกดปุ่ม
 * ข้อกำหนด 4.6: scan_checks = ผลกรอง/ผลยืนยันสแกน S2 S3 S5 แยกจากข้อมูลดิบ
 * ข้อกำหนด 3.7 + 17: employee_forms = แบบฟอร์มประวัติ (form=profile) และข้อมูลลดหย่อนภาษี (form=tax) ที่พนักงานกรอกใน LINE
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete(); // ผู้รับ
            $table->string('code', 4);                                         // N01–N85
            $table->string('level', 8);                                        // urgent | normal | summary
            $table->string('title');
            $table->text('body');
            $table->json('buttons')->nullable();                               // [{label, path}] ไม่เกิน 3 ปุ่ม (ข้อ 8.8)
            $table->string('dedupe_key')->nullable()->unique();                // เตือนตามเวลา ส่งครั้งเดียวต่อขั้น
            $table->string('status', 8)->default('queued');                    // queued | sent | failed | skipped
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('clicked_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::create('scan_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->string('rule', 2);                                         // S2 | S3 | S5
            $table->dateTime('punched_at');                                    // สแกนที่ถาม
            $table->string('detail')->nullable();
            $table->string('status', 8)->default('pending');                   // pending | yes | no | expired
            $table->foreignId('answered_by_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'work_date']);
        });

        Schema::create('employee_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('form', 8);                                         // profile | tax
            $table->unsignedSmallInteger('year')->default(0);                  // ปีภาษี (profile = 0)
            $table->string('section', 20);
            $table->text('data')->nullable();                                  // encrypted:array (เลขบัตรคนในครอบครัว ข้อ 17.4)
            $table->string('attachment_path')->nullable();
            $table->string('status', 10)->default('draft');                    // draft | submitted | returned | verified
            $table->string('note')->nullable();                                // เหตุผลที่ HR ส่งกลับ
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'form', 'year', 'section']);
        });

        // ข้อกำหนด 4.6 มีผลเมื่อเริ่มใช้ระบบจริง (2570) — ปี 2569 ยังเทียบกับ LegacyHR (สแกนซ้ำ 1 นาที ไม่ถามยืนยัน)
        $now = now();
        DB::table('hr_settings')->insert([
            ['key' => 'dup_window_minutes', 'value' => '1', 'effective_from' => '2000-01-01', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'dup_window_minutes', 'value' => '3', 'effective_from' => '2027-01-01', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'scan_confirm', 'value' => 'true', 'effective_from' => '2027-01-01', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        DB::table('hr_settings')->whereIn('key', ['dup_window_minutes', 'scan_confirm'])->delete();
        Schema::dropIfExists('employee_forms');
        Schema::dropIfExists('scan_checks');
        Schema::dropIfExists('hr_notifications');
    }
};
