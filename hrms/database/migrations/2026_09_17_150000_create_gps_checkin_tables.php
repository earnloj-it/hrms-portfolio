<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // จุดลงเวลา GPS — 1 ไซต์มีได้หลายจุด (หน้างาน, แคมป์, สำนักงานสนาม)
        Schema::create('checkin_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedSmallInteger('radius_m')->default(150);
            $table->boolean('allow_all_employees')->default(false); // เช่น สำนักงานใหญ่ ใครก็ลงได้
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // สิทธิ์ลงเวลานอกไซต์ตัวเองรายคน (เช่น โฟร์แมนที่วิ่งหลายไซต์)
        Schema::create('checkin_location_employee', function (Blueprint $table) {
            $table->foreignId('checkin_location_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->primary(['checkin_location_id', 'employee_id']);
        });

        // ผูกอุปกรณ์: 1 คนลงเวลาได้จากเครื่องที่อนุมัติแล้วเท่านั้น (กันฝากเพื่อนลงเวลา)
        Schema::create('employee_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();      // sha256 ของ cookie token — ไม่เก็บ token จริง
            $table->string('label')->nullable();             // สรุปจาก User-Agent
            $table->string('status', 10)->default('pending'); // pending | approved | revoked
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'status']);
        });

        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->foreignId('checkin_location_id')->nullable()->after('work_code')->constrained()->nullOnDelete();
            $table->foreignId('employee_device_id')->nullable()->after('checkin_location_id')->constrained()->nullOnDelete();
            $table->decimal('latitude', 10, 7)->nullable()->after('employee_device_id');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->unsignedSmallInteger('accuracy_m')->nullable()->after('longitude');
            $table->unsignedInteger('distance_m')->nullable()->after('accuracy_m');
            $table->string('selfie_path')->nullable()->after('distance_m');
            $table->string('ip', 45)->nullable()->after('selfie_path');
            $table->string('flag_reason')->nullable()->after('ip'); // ไม่ว่าง = น่าสงสัย ให้ HR ตรวจ
        });
    }

    public function down(): void
    {
        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('checkin_location_id');
            $table->dropConstrainedForeignId('employee_device_id');
            $table->dropColumn(['latitude', 'longitude', 'accuracy_m', 'distance_m', 'selfie_path', 'ip', 'flag_reason']);
        });
        Schema::dropIfExists('employee_devices');
        Schema::dropIfExists('checkin_location_employee');
        Schema::dropIfExists('checkin_locations');
    }
};
