<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** ลาไม่รับค่าจ้าง (02) มีสิทธิปีละ 5 วัน ทุกประเภทพนักงาน (คำสั่ง 12 ธ.ค. 2026) — เดิมไม่จำกัดวัน */
return new class extends Migration
{
    public function up(): void
    {
        $rules = array_map(fn (string $type) => ['employment_type' => $type, 'min_months' => 0, 'days' => 5], ['monthly', 'daily', 'lumpsum']);
        DB::table('leave_types')->where('code', '02')->update(['quota_rules' => json_encode($rules)]);
    }

    public function down(): void
    {
        DB::table('leave_types')->where('code', '02')->update(['quota_rules' => null]);
    }
};
