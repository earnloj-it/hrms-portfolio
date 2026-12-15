<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * คำขอที่ยื่น/อนุมัติจาก LINE (LIFF): ผู้อนุมัติเป็น "พนักงาน" ที่ไม่มีบัญชีเว็บ จึงเก็บรหัสพนักงานแยกจาก decided_by / approved1_by (users)
 * ใบบันทึกเวลา: รหัสสาเหตุ T01–T05 และหลักฐานแนบ (ข้อกำหนด 5.2)
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['leave_requests', 'time_adjustments', 'ot_requests'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->foreignId('decided_by_employee_id')->nullable()->constrained('employees')->nullOnDelete();
                if ($name !== 'ot_requests') {
                    $table->foreignId('approved1_by_employee_id')->nullable()->constrained('employees')->nullOnDelete();
                }
            });
        }
        Schema::table('time_adjustments', function (Blueprint $table) {
            $table->string('cause', 3)->nullable();
            $table->string('attachment_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('time_adjustments', fn (Blueprint $table) => $table->dropColumn(['cause', 'attachment_path']));
        foreach (['leave_requests', 'time_adjustments', 'ot_requests'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dropConstrainedForeignId('decided_by_employee_id');
                if ($name !== 'ot_requests') {
                    $table->dropConstrainedForeignId('approved1_by_employee_id');
                }
            });
        }
    }
};
