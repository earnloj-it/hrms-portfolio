<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** ขั้นตอนพ้นสภาพ (App\Services\Offboarding) ทำแล้วเมื่อไร — ทำครั้งเดียวต่อคน */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->timestamp('offboarded_at')->nullable();
        });
        // คนที่พ้นสภาพก่อนมีขั้นตอนนี้ ไม่ย้อนทำ (กันคืนแรกสั่งลบผู้ใช้ในเครื่องสแกน/ย้ายลูกน้องของคนเก่าทั้งหมดทีเดียว)
        DB::table('employees')->where('status', 'resigned')->orWhereDate('end_date', '<', today())->update(['offboarded_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('offboarded_at');
        });
    }
};
