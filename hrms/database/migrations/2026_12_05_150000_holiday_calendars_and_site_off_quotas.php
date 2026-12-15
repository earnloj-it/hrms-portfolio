<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ข้อกำหนดข้อ 3.x ปฏิทินวันหยุด 2 ชนิด: สำนักงาน (CAL-OFFICE) / ไซต์งาน (CAL-SITE)
 * - holidays.calendar: ว่าง = ใช้ทั้งสองปฏิทิน (วันหยุดเดิมปี 2569 ทั้งหมด), office, site
 * - employees.holiday_calendar: ปฏิทินที่พนักงานใช้ (ย้ายสำนักงาน↔ไซต์ HR แก้ที่ฟอร์มพนักงาน)
 * - site_off_quotas: แผนโควตาวันหยุดรายเดือนของพนักงานไซต์งาน (เดือนละ 3 หรือ 4 วัน รวม 42 วัน/ปี — SITE_OFF_YEAR)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('holidays', function (Blueprint $table) {
            $table->string('calendar', 6)->nullable()->after('type');
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->string('holiday_calendar', 6)->default('office')->after('shift_id');
        });
        Schema::create('site_off_quotas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('month'); // วันที่ 1 ของเดือน
            $table->unsignedTinyInteger('days');
            $table->timestamps();
            $table->unique(['employee_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_off_quotas');
        Schema::table('employees', fn (Blueprint $table) => $table->dropColumn('holiday_calendar'));
        Schema::table('holidays', fn (Blueprint $table) => $table->dropColumn('calendar'));
    }
};
