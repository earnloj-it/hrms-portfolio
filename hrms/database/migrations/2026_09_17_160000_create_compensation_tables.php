<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // รายการรับ–หัก: คงรหัสเดิมของ LegacyHR (ST0001…) เพื่อเทียบ shadow payroll รายรายการได้ตรงตัว
        Schema::create('pay_items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->string('name_en')->nullable();
            $table->string('side', 10);        // income | deduction
            $table->string('calc_type', 10);   // constant (ประจำทุกงวด) | period (คีย์รายงวด) | auto (ระบบคำนวณ) | fund | loan
            $table->boolean('is_taxable')->default(true);
            $table->boolean('is_sso_base')->default(false); // นับเป็นฐานประกันสังคมหรือไม่ — รอ HR/บัญชียืนยันรายตัว
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // ประวัติเงินเดือน/ค่าจ้าง (มีผลตั้งแต่วันที่) — แถวล่าสุดที่ effective_date <= วันนี้ = อัตราปัจจุบัน
        Schema::create('employee_salaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('effective_date');
            $table->decimal('base_salary', 12, 2);
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['employee_id', 'effective_date']);
        });

        // รายการรับ–หักประจำรายคน (ค่าตำแหน่ง ค่าครองชีพ ค่าวิชาชีพ ฯลฯ)
        Schema::create('employee_pay_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pay_item_id')->constrained();
            $table->decimal('amount', 12, 2);
            $table->date('effective_date');
            $table->date('end_date')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'pay_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_pay_items');
        Schema::dropIfExists('employee_salaries');
        Schema::dropIfExists('pay_items');
    }
};
