<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** OT คนงานรายเดือนต่อไซต์ที่ดึงจาก ADMS (hr:pull-adms-ot) + ชื่อไซต์ใน ADMS ของแต่ละไซต์ — หน้าฝ่ายบริหารเทียบกับ OT โฟร์แมน */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('adms_site_ot', function (Blueprint $table) {
            $table->id();
            $table->char('month', 7);   // Y-m
            $table->string('site', 191);
            $table->unsignedInteger('workers');
            $table->unsignedInteger('ot_workers');
            $table->decimal('ot_hours', 9, 1);
            $table->timestamps();
            $table->unique(['month', 'site']);
        });
        Schema::table('sites', function (Blueprint $table) {
            $table->string('adms_site', 191)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn('adms_site');
        });
        Schema::dropIfExists('adms_site_ot');
    }
};
