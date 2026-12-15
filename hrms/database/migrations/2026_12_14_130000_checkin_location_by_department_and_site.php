<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * สิทธิ์ลงเวลาที่จุด GPS ตามหน่วยงานและตามไซต์งาน (ผู้ใช้กำหนด 14 ธ.ค. 2569)
 * เก็บแค่ว่าจุดเปิดให้หน่วยงาน/ไซต์ไหน — ใครมีสิทธิ์ดูจากสังกัด ณ ตอนลงเวลา · หน่วยงานแม่รวมหน่วยงานย่อย
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checkin_location_department', function (Blueprint $table) {
            $table->foreignId('checkin_location_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->primary(['checkin_location_id', 'department_id']);
        });
        Schema::create('checkin_location_site', function (Blueprint $table) {
            $table->foreignId('checkin_location_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->primary(['checkin_location_id', 'site_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checkin_location_site');
        Schema::dropIfExists('checkin_location_department');
    }
};
