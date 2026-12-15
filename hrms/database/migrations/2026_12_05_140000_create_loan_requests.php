<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** คำขอกู้เงินสวัสดิการ + ผู้ค้ำ 2 คน (ข้อกำหนด 19.2–19.3 รอบแรก: ยื่น · ผู้ค้ำตอบรับ · รอพิจารณา) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loan_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained();
            $table->string('type', 2);                          // L1 | L2
            $table->string('purpose', 500);
            $table->decimal('amount', 10, 2);
            $table->unsignedTinyInteger('installments');
            $table->string('status', 12)->default('guarantors'); // guarantors | pending | cancelled
            $table->timestamp('declared_at');                    // คำรับรองผู้กู้ (ส่วนที่ 3)
            $table->timestamps();
        });

        Schema::create('loan_guarantors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained();
            $table->string('status', 10)->default('waiting');    // waiting | accepted | declined
            $table->timestamp('responded_at')->nullable();        // ยินยอม = รับรองว่าไม่ใช่คู่สมรสของผู้กู้ (LG2)
            $table->timestamps();
            $table->unique(['loan_request_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_guarantors');
        Schema::dropIfExists('loan_requests');
    }
};
