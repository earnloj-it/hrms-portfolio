<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** บันทึกความยินยอม PDPA (ข้อกำหนด 15.1, 16.2) — กดยินยอมใน LINE ก่อนผูกบัญชี; ถอนแล้วเก็บประวัติไว้ ไม่ลบแถว */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pdpa_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('notice_version', 20);           // ฉบับประกาศความเป็นส่วนตัวที่รับทราบ
            $table->string('biometric', 6);                 // face | finger | none (ไม่ยินยอม = ลงเวลาวิธีอื่น)
            $table->string('line_user_id', 64)->nullable(); // ยินยอมผ่านบัญชี LINE ใด
            $table->timestamp('consented_at');
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pdpa_consents');
    }
};
