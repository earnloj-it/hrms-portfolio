<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * สายอนุมัติตั้งที่หน่วยงาน (ผู้ใช้กำหนด 14 ธ.ค. 2569) — ชุดเดียวกับผังองค์กร ลา และ OT
 *   departments.head_employee_id     — หัวหน้าหน่วยงาน/PM = ผู้อนุมัติลำดับ 1 ของคนในหน่วยงาน
 *   departments.director_employee_id — กรรมการที่กำกับ = ลำดับ 2 ของลากิจ/พักร้อน
 * employees.manager_id / director_id ยังเป็นค่าที่ใช้อนุมัติจริง: ตรงกับหน่วยงาน = ตามหน่วยงาน, ต่าง = ข้อยกเว้นรายคน
 * ข้อมูลตั้งต้น = คนที่พนักงานส่วนใหญ่ของหน่วยงานส่งให้อยู่แล้ว จึงไม่แตะแถวพนักงาน (ผลอนุมัติคงเดิม)
 * PM ของไซต์ (sites.pm_employee_id) เลิกใช้ — ใช้หัวหน้าของหน่วยงานโครงการที่ผูกกับไซต์แทน
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->foreignId('head_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('director_employee_id')->nullable()->constrained('employees')->nullOnDelete();
        });
        $people = DB::table('employees')->where('status', '!=', 'resigned')->whereNotNull('department_id')->get(['department_id', 'manager_id', 'director_id']);
        foreach ($people->groupBy('department_id') as $id => $members) {
            $most = fn (string $field) => $members->pluck($field)->filter()->countBy()->sortDesc()->keys()->first();
            DB::table('departments')->where('id', $id)->update(['head_employee_id' => $most('manager_id'), 'director_employee_id' => $most('director_id')]);
        }
        Schema::table('sites', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pm_employee_id');
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->foreignId('pm_employee_id')->nullable()->constrained('employees')->nullOnDelete();
        });
        Schema::table('departments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('head_employee_id');
            $table->dropConstrainedForeignId('director_employee_id');
        });
    }
};
