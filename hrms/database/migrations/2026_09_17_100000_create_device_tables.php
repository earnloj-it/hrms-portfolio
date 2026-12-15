<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // เครื่องสแกน ZKTeco ที่อนุญาตให้ push เข้าระบบ (whitelist ด้วย Serial Number)
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->string('sn', 50)->unique();
            $table->string('name');
            $table->string('location')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('last_ip', 45)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->string('push_version', 20)->nullable();
            $table->timestamps();
        });

        // คิวคำสั่งถึงเครื่อง — เครื่องมารับตอน GET /iclock/getrequest แล้วรายงานผลที่ POST /iclock/devicecmd
        Schema::create('device_commands', function (Blueprint $table) {
            $table->id();
            $table->string('sn', 50)->index();
            $table->string('command', 500);
            $table->string('status', 10)->default('pending'); // pending | sent | done
            $table->integer('return_code')->nullable();
            $table->string('raw_result', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
        });

        Schema::create('device_logs', function (Blueprint $table) {
            $table->id();
            $table->string('sn', 50)->nullable()->index();
            $table->string('ip', 45)->nullable();
            $table->text('raw_log');
            $table->timestamps();
        });

        // ข้อมูลลงเวลาดิบ (นิ้ว/GPS/manual) — ห้ามแก้ไข การปรับแก้เก็บแยกเป็น adjustment
        Schema::create('attendance_punches', function (Blueprint $table) {
            $table->id();
            $table->string('source', 10)->default('finger'); // finger | gps | manual
            $table->string('device_sn', 50)->nullable();
            $table->string('pin', 24);                       // รหัสบนเครื่องสแกน = employees.scan_pin
            $table->dateTime('punched_at');
            $table->unsignedTinyInteger('status')->nullable();      // 0=เข้า 1=ออก ... ตามเครื่อง
            $table->unsignedTinyInteger('verify_type')->nullable(); // 1=นิ้ว 15=หน้า ...
            $table->string('work_code', 24)->nullable();
            $table->timestamps();

            // เครื่อง retry ก้อนเดิมได้ → กันซ้ำที่ระดับ DB
            $table->unique(['device_sn', 'pin', 'punched_at'], 'punch_unique');
            $table->index(['pin', 'punched_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_punches');
        Schema::dropIfExists('device_logs');
        Schema::dropIfExists('device_commands');
        Schema::dropIfExists('devices');
    }
};
