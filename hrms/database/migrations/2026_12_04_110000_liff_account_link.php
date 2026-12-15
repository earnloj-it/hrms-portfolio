<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ผูกบัญชี LINE กับรหัสพนักงาน (ข้อกำหนด 9.6) — HR ออกรหัสยืนยัน พนักงานผูกครั้งแรกใน LIFF */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('line_user_id', 64)->nullable()->unique();
            $table->timestamp('line_linked_at')->nullable();
            $table->string('line_link_code')->nullable();              // hash ของรหัสยืนยัน
            $table->timestamp('line_link_code_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropUnique(['line_user_id']);
            $table->dropColumn(['line_user_id', 'line_linked_at', 'line_link_code', 'line_link_code_expires_at']);
        });
    }
};
