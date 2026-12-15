<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ยอดยกมาจากระบบเดิม (LegacyHR) ต่อคน/ประเภท/ปี — ใช้เฉพาะปีที่ย้ายระบบ
        //  entitlement: สิทธิ์ของปีนั้นตามที่ระบบเดิมคำนวณไว้ (รวม pro-rate/ยกยอด) → แทนที่กติกาในระบบใหม่เฉพาะปีนั้น (null = ใช้กติกา)
        //  used: วันลาที่ใช้ไปแล้วในระบบเดิม → บวกเข้ากับใบลาในระบบใหม่
        Schema::create('leave_opening_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('entitlement', 5, 2)->nullable();
            $table->decimal('used', 5, 2)->default(0);
            $table->string('source', 30)->default('legacyhr');
            $table->timestamps();

            $table->unique(['employee_id', 'leave_type_id', 'year'], 'leave_opening_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_opening_balances');
    }
};
