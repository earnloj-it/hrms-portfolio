<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->time('start_time');
            $table->time('end_time');
            $table->time('break_start')->nullable();
            $table->time('break_end')->nullable();
            $table->json('work_days');                                  // ISO weekday 1=จันทร์ … 7=อาทิตย์
            $table->unsignedSmallInteger('late_grace_minutes')->default(0); // LegacyHR: เริ่มนับสายทันที = 0
            $table->boolean('is_default')->default(false);              // กะของพนักงานที่ไม่ได้ระบุกะ
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('shift_id')->nullable()->after('site_id')->constrained()->nullOnDelete();
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name');
            $table->string('type', 10)->default('public'); // public = นักขัตฤกษ์ | company = วันหยุดบริษัท
            $table->timestamps();
        });

        // สรุปเวลารายวันต่อคน — สร้างจาก attendance_punches โดย AttendanceProcessor (คำนวณซ้ำได้จนกว่าจะล็อกงวด)
        Schema::create('attendance_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->foreignId('shift_id')->nullable()->constrained()->nullOnDelete();
            $table->string('day_type', 12);   // workday | weekly_off | holiday
            $table->string('status', 12);     // present | late | incomplete | absent | off | holiday | pending
            $table->dateTime('first_in')->nullable();
            $table->dateTime('last_out')->nullable();
            $table->unsignedSmallInteger('punch_count')->default(0);
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->unsignedSmallInteger('early_leave_minutes')->default(0);
            $table->unsignedSmallInteger('worked_minutes')->default(0);
            $table->decimal('absent_days', 3, 1)->default(0); // 0 | 0.5 (สแกนไม่ครบ) | 1
            $table->boolean('is_locked')->default(false);
            $table->timestamp('computed_at')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'work_date']);
            $table->index(['work_date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_days');
        Schema::dropIfExists('holidays');
        Schema::table('employees', fn (Blueprint $table) => $table->dropConstrainedForeignId('shift_id'));
        Schema::dropIfExists('shifts');
    }
};
