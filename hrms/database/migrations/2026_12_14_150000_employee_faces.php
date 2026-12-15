<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ลงเวลาสำรองด้วยการสแกนใบหน้า แทนภาพถ่ายหน้างาน (ผู้ใช้กำหนด 14 ธ.ค. 2569)
 *   employee_faces — แม่แบบใบหน้า (ชุดตัวเลขจากโมเดล เข้ารหัส) ของคนที่ยินยอมแล้ว · ไม่เก็บรูป
 *   attendance_punches.face_distance — ระยะห่างใบหน้าตอนลงเวลา (ยิ่งน้อยยิ่งเหมือน) ไว้ให้ HR ดูเคสก้ำกึ่ง
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_faces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('embedding');           // เข้ารหัสด้วย APP_KEY
            $table->string('model', 30);         // เปลี่ยนโมเดล = แม่แบบเดิมใช้ไม่ได้ ต้องบันทึกใหม่
            $table->timestamp('consented_at');   // PDPA ม.26: ความยินยอมโดยชัดแจ้งสำหรับข้อมูลชีวภาพ
            $table->timestamps();
        });
        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->decimal('face_distance', 5, 4)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->dropColumn('face_distance');
        });
        Schema::dropIfExists('employee_faces');
    }
};
