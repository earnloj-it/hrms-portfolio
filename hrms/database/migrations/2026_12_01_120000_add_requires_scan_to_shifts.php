<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** กะ "ไม่ต้องลงเวลา" (LegacyHR: กำหนดกะการทำงานโดยไม่ต้องลงเวลา เช่น พนักงานขับรถ) — วันทำงานนับว่ามาปกติ ไม่คิดสาย/ขาดจากการสแกน */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->boolean('requires_scan')->default(true)->after('late_grace_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('shifts', fn (Blueprint $table) => $table->dropColumn('requires_scan'));
    }
};
