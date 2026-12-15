<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ทำเงินเดือนรุ่นแรก (ดู App\Services\PayrollService, App\Support\Deductions)
 *  - employee_deductions: "ใครหักอะไร" — 1 แถวต่อคนต่อรายการหัก (ติ๊ก + ยอดประจำ/ยอดรวม) ไม่มีแถว = ใช้ค่าเริ่มต้นของรายการนั้น
 *  - payroll_inputs: ตัวเลขที่คีย์รายเดือน (ค่าไฟ, คืนค่าวัสดุ/ค่าบัตร, อื่นๆ = บาท; ขาดงาน = วัน)
 *  - payslips: สลิปที่ "ออก" แล้ว (ตัวเลขนิ่ง ใช้คิดยอดคงเหลือของรายการแบบมียอด)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_deductions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);                              // คีย์ใน Deductions::KINDS
            $table->boolean('enabled');
            $table->string('mode', 10)->nullable();                  // ภงด.: pnd3 (% ของรายรับ) | pnd1 (ใส่ยอด)
            $table->decimal('amount', 12, 2)->nullable();            // ยอดประจำต่อเดือน
            $table->decimal('principal', 12, 2)->nullable();         // ยอดรวมที่ต้องหัก / เป้าสะสม (ว่าง = หักไปเรื่อย ๆ)
            $table->decimal('opening_paid', 12, 2)->default(0);      // หัก/สะสมมาแล้วก่อนเข้าระบบ
            $table->string('note')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'kind']);
        });

        Schema::create('payroll_inputs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('kind', 20);
            $table->decimal('value', 12, 2);                         // บาท (ขาดงาน = จำนวนวัน)
            $table->timestamps();
            $table->unique(['employee_id', 'year', 'month', 'kind']);
            $table->index(['year', 'month']);
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->decimal('salary', 12, 2)->nullable();   // อัตราเงินเดือนที่ใช้
            $table->decimal('income', 12, 2);
            $table->decimal('deduction', 12, 2);
            $table->decimal('net', 12, 2);
            $table->json('lines');
            $table->json('info')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'year', 'month']);
            $table->index(['year', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('payroll_inputs');
        Schema::dropIfExists('employee_deductions');
    }
};
