<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ข่าวสารและประกาศ (ข้อกำหนด 11) ฉบับเริ่มต้น: ฝ่ายบุคคลลงประกาศที่เว็บ พนักงานอ่าน/กดรับทราบใน LINE — เก็บหลักฐานการรับทราบรายคน (11.4) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('body');
            $table->dateTime('published_at')->nullable();      // ว่าง = ฉบับร่าง
            $table->date('expires_on')->nullable();             // พ้นวันนี้ = ซ่อนจากหน้าข่าวสาร
            $table->boolean('requires_ack')->default(false);    // ต้องกดรับทราบ
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('announcement_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->dateTime('read_at');
            $table->dateTime('acknowledged_at')->nullable();
            $table->unique(['announcement_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_reads');
        Schema::dropIfExists('announcements');
    }
};
