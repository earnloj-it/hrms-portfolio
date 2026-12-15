<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * กฎบริษัท (ระเบียบ 1 มี.ค. 2568 + บันทึก HR.008/HR.009-2569 + ขั้นตอน OT/เงินเดือน)
 *  - hr_settings: ตัวเลขของกฎที่ HR แก้ได้จากหน้า "กฎบริษัท" (ค่าเริ่มต้นอยู่ที่ config/hr.php)
 *  - warning_letters: ใบเตือน (สายสะสม = ระบบเสนอ, เรื่องอื่น = HR บันทึก) ใช้คิดหักโบนัส
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        Schema::create('warning_letters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');                 // ปี ค.ศ. ที่นับสถิติ (โบนัสคิดรายปี)
            $table->string('category', 20);                       // late | absence | insubordination | neglect | negligence | illegal | other
            $table->string('subject')->nullable();                // "เรื่องเดียวกัน" ของข้อ 2.2–2.3 (ว่าง = ใช้หมวด)
            $table->string('kind', 10)->default('written');       // written | verbal (เตือนด้วยวาจาไม่หักโบนัส)
            $table->unsignedTinyInteger('sequence')->nullable();  // สาย: ครั้งที่ 1–3, 4 = ผิดร้ายแรง (ครบ 360 นาที)
            $table->unsignedSmallInteger('late_minutes')->nullable(); // นาทีสายสะสม ณ วันที่ระบบเสนอ
            $table->date('issued_date')->nullable();
            $table->text('detail')->nullable();
            $table->string('status', 10)->default('pending');     // pending (รอ HR ออก) | issued | cancelled
            $table->boolean('is_auto')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'year', 'category']);
        });

        Schema::table('employees', function (Blueprint $table) {
            // เพดาน OT: general = เงินเดือน+OT ≤ 45,000 | senior (Draft/วิศวกร/หัวหน้างาน) ≤ 48,000
            $table->string('ot_cap_group', 10)->default('general')->after('employment_type');
            // เพดานเฉพาะคน: จ่าย OT ต่อเดือนไม่เกินจำนวนนี้ (แทนสูตรเพดานกลุ่ม)
            $table->decimal('ot_cap_amount', 10, 2)->nullable()->after('ot_cap_group');
        });

        Schema::table('leave_types', function (Blueprint $table) {
            $table->boolean('block_adjacent_holiday')->default(false)->after('requires_attachment'); // ห้ามลาติดวันหยุดบริษัท
            $table->foreignId('use_after_type_id')->nullable()->after('shares_quota_with_id')->constrained('leave_types')->nullOnDelete(); // ต้องใช้สิทธิ์ประเภทนี้หมดก่อน
            $table->boolean('unlimited_quota')->default(false)->after('quota_rules');       // ได้รับค่าจ้างแต่ไม่จำกัดวัน (ตามใบรับรองแพทย์)
            $table->boolean('count_calendar_days')->default(false)->after('unlimited_quota'); // นับรวมวันหยุด (ลาคลอด)
            $table->unsignedSmallInteger('paid_days_limit')->nullable()->after('is_paid');   // บริษัทจ่ายค่าจ้างไม่เกินกี่วัน (ว่าง = ทุกวันที่ลา)
            $table->boolean('paid_during_probation')->default(true)->after('paid_days_limit'); // false = ทดลองงานลาได้แต่ไม่รับค่าจ้าง
            $table->boolean('counts_for_bonus')->default(false)->after('paid_during_probation'); // นับรวมวันลาในเกณฑ์หักโบนัส (HR.009 ข้อ 3)
        });

        Schema::table('leave_requests', function (Blueprint $table) {
            // ป่วยจากงาน / ผ่าตัดจำเป็น / เหตุจำเป็นอันสมควร → HR ติ๊กไม่นับในเกณฑ์โบนัส
            $table->boolean('exclude_from_bonus')->default(false)->after('reason');
        });
    }

    public function down(): void
    {
        Schema::table('leave_requests', fn (Blueprint $table) => $table->dropColumn('exclude_from_bonus'));
        Schema::table('leave_types', function (Blueprint $table) {
            $table->dropConstrainedForeignId('use_after_type_id');
            $table->dropColumn(['block_adjacent_holiday', 'unlimited_quota', 'count_calendar_days', 'paid_days_limit', 'paid_during_probation', 'counts_for_bonus']);
        });
        Schema::table('employees', fn (Blueprint $table) => $table->dropColumn(['ot_cap_group', 'ot_cap_amount']));
        Schema::dropIfExists('warning_letters');
        Schema::dropIfExists('hr_settings');
    }
};
