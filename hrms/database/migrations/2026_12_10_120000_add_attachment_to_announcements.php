<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ไฟล์แนบของประกาศ (ข้อกำหนด 11.3): PDF หรือรูป 1 ไฟล์ */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcements', fn (Blueprint $table) => $table->string('attachment_path')->nullable()->after('body'));
    }

    public function down(): void
    {
        Schema::table('announcements', fn (Blueprint $table) => $table->dropColumn('attachment_path'));
    }
};
