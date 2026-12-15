<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ผลตรวจไฟล์แนบอัตโนมัติ (App\Services\DocumentCheck): ok / unverified · null = ไม่ได้ตรวจ
        Schema::table('leave_requests', fn (Blueprint $table) => $table->string('attachment_check', 20)->nullable());
    }

    public function down(): void
    {
        Schema::table('leave_requests', fn (Blueprint $table) => $table->dropColumn('attachment_check'));
    }
};
