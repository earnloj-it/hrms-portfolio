<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * คำขอเอกสารจาก LINE (ข้อกำหนด 9.5) — ระบบรับและติดตามคำขอเท่านั้น HR ทำเอกสารนอกระบบ ออฟฟิศส่งตัวจริง (ผู้ใช้กำหนด 14 ธ.ค. 2569)
 * ยื่นแล้ว → รับคำขอแล้ว → ส่งเอกสารแล้ว · หรือ ปฏิเสธ (มีเหตุผล) / ยกเลิก (พนักงาน ก่อน HR รับ)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('purpose', 20);
            $table->string('purpose_note', 255)->nullable();
            $table->unsignedTinyInteger('copies')->default(1);
            $table->string('language', 2)->default('th');
            $table->string('agency', 255)->nullable();
            $table->string('status', 20)->default('submitted')->index();
            $table->string('reject_reason', 255)->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_requests');
    }
};
