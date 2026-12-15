<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ลารายชั่วโมง (1 ชม. = 0.125 วัน ต้องการทศนิยม 3 ตำแหน่ง) + ผู้ปฏิบัติงานแทน (ข้อกำหนด 6.2 ข้อ 3–4) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->decimal('days', 6, 3)->change();
            $table->foreignId('substitute_employee_id')->nullable()->after('employee_id')->constrained('employees')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('substitute_employee_id');
            $table->decimal('days', 5, 1)->change();
        });
    }
};
