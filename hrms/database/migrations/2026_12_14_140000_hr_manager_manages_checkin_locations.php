<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * HR Manager ตั้งจุดลงเวลา GPS ได้ (ผู้ใช้กำหนด 14 ธ.ค. 2569) — seeder ให้สิทธิ์กับ role ที่มีอยู่แล้วเฉพาะ permission ใหม่
 * permission ชุดนี้มีมาก่อน จึงต้องเติมให้ role เดิมที่นี่ · ฐานที่ยังไม่มี role (ติดตั้งใหม่/เทส) seeder จัดการเอง
 */
return new class extends Migration
{
    private const PERMISSIONS = ['checkin_location.view', 'checkin_location.create', 'checkin_location.update', 'checkin_location.delete'];

    public function up(): void
    {
        Role::where('name', 'hr_manager')->where('guard_name', 'web')->first()
            ?->givePermissionTo(Permission::whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->get());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Role::where('name', 'hr_manager')->where('guard_name', 'web')->first()
            ?->revokePermissionTo(Permission::whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->get());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
