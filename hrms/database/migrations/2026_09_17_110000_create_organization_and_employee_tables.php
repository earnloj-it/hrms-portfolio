<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ฝ่าย/แผนก แบบต้นไม้ (parent_id) — รหัสตาม LegacyHR เช่น D012
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->foreignId('parent_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('positions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedSmallInteger('level')->default(0); // มาก = อาวุโสกว่า
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // สำนักงาน/ไซต์งานก่อสร้าง — ใช้เป็น scope สิทธิ์ และ (เฟสถัดไป) จุดลงเวลา GPS
        Schema::create('sites', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('type', 10)->default('site'); // office | site
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('employee_code', 20)->unique();   // รหัสพนักงาน (= รหัส LegacyHR เดิม)
            $table->string('scan_pin', 24)->nullable()->unique(); // PIN บนเครื่องสแกน → attendance_punches.pin
            $table->string('prefix', 20)->nullable();
            $table->string('first_name', 100);
            $table->string('last_name', 100)->nullable();
            $table->string('nickname', 80)->nullable();
            $table->string('name_en', 150)->nullable();
            $table->text('national_id')->nullable();          // encrypted cast (PDPA)
            $table->date('birth_date')->nullable();
            $table->string('gender', 10)->nullable();         // male | female
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('position_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('site_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('employment_type', 10)->default('monthly'); // monthly | daily | lumpsum
            $table->string('status', 10)->default('active');           // probation | active | resigned
            $table->date('start_date')->nullable();
            $table->date('probation_end_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('photo_path')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'department_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('employee_id')->nullable()->unique()->after('id')->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true)->after('password');
            $table->boolean('must_change_password')->default(false)->after('is_active');
        });

        // ขอบเขตข้อมูลของ role: self < team < department < site < all
        Schema::table('roles', function (Blueprint $table) {
            $table->string('data_scope', 12)->default('self')->after('guard_name');
            $table->string('label')->nullable()->after('name');
        });

        // scope เพิ่มรายคน เช่น HR ไซต์ ดูได้หลายไซต์/หลายแผนกนอกเหนือจากของตัวเอง
        Schema::create('user_scopes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('scope_type', 12); // department | site
            $table->unsignedBigInteger('scope_id');
            $table->timestamps();

            $table->unique(['user_id', 'scope_type', 'scope_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_scopes');
        Schema::table('roles', fn (Blueprint $table) => $table->dropColumn(['data_scope', 'label']));
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('employee_id');
            $table->dropColumn(['is_active', 'must_change_password']);
        });
        Schema::dropIfExists('employees');
        Schema::dropIfExists('sites');
        Schema::dropIfExists('positions');
        Schema::dropIfExists('departments');
    }
};
