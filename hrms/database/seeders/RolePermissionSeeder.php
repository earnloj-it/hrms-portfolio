<?php

namespace Database\Seeders;

use App\Support\DataScope;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * สิทธิ์ + role ตั้งต้น — รันซ้ำได้ (idempotent)
 * role ที่มีอยู่แล้ว: ไม่ทับสิ่งที่ HR ปรับเอง — เติมให้เฉพาะสิทธิ์ที่ "เพิ่งเกิดใหม่" ในรอบนี้ (โมดูลใหม่) ตามค่าตั้งต้น
 */
class RolePermissionSeeder extends Seeder
{
    public const MODULES = [
        'employee' => 'พนักงาน',
        'department' => 'หน่วยงาน',
        'position' => 'ตำแหน่ง',
        'site' => 'ไซต์งาน',
        'device' => 'เครื่องสแกน',
        'shift' => 'กะการทำงาน',
        'holiday' => 'วันหยุด',
        'leave_type' => 'ประเภทการลา',
        'checkin_location' => 'จุดลงเวลา GPS',
        'pay_item' => 'รายการรับ–หัก',
        'warning' => 'ใบเตือน',
        'news' => 'ข่าวสาร/ประกาศ',
        'user' => 'ผู้ใช้',
        'role' => 'บทบาท/สิทธิ์',
    ];

    public const ACTIONS = ['view' => 'ดู', 'create' => 'เพิ่ม', 'update' => 'แก้ไข', 'delete' => 'ลบ'];

    public const EXTRA = [
        'employee.view_sensitive' => 'ดูข้อมูลอ่อนไหว (เลขบัตร ฯลฯ)',
        'employee.export' => 'ส่งออกข้อมูลพนักงาน',
        'leave.view' => 'ดูใบลา',
        'leave.create' => 'ยื่นใบลา',
        'leave.approve' => 'อนุมัติใบลาของลูกทีม',
        'leave.manage' => 'จัดการใบลาทุกคน (HR: อนุมัติ/ยกเลิก/คีย์แทน)',
        'ot.view' => 'ดูคำขอ OT',
        'ot.create' => 'ยื่นคำขอ OT',
        'ot.approve' => 'อนุมัติ OT ของลูกทีม',
        'ot.manage' => 'จัดการ OT ทุกคน (HR)',
        'adjust.view' => 'ดูคำขอปรับเวลา',
        'adjust.create' => 'ยื่นคำขอปรับเวลา',
        'adjust.approve' => 'อนุมัติปรับเวลาของลูกทีม',
        'adjust.manage' => 'จัดการคำขอปรับเวลาทุกคน (HR)',
        'period.view' => 'ดูงวดเวลา',
        'period.manage' => 'ล็อก/ปลดล็อกงวด',
        'executive.view' => 'ดูแดชบอร์ดฝ่ายบริหาร',
        'report.view' => 'ดูรายงานสรุปเวลา',
        'report.export' => 'ส่งออกรายงาน Excel',
        'checkin.use' => 'ลงเวลาผ่าน GPS (มือถือ)',
        'checkin.manage' => 'อนุมัติอุปกรณ์ลงเวลา + ดูรูป selfie',
        'salary.view' => 'ดูเงินเดือน/รายการรับ–หักรายคน',
        'salary.manage' => 'แก้ไขเงินเดือน/รายการรับ–หักรายคน',
        'deduction.view' => 'ดูรายการหักรายคน (ไม่เห็นเงินเดือน)',
        'deduction.manage' => 'แก้ไขรายการหักรายคน',
        'attendance.view' => 'ดูการสแกน/สรุปเวลา',
        'attendance.process' => 'สั่งประมวลผลเวลาใหม่',
        'activity.view' => 'ดูประวัติการแก้ไข (Audit log)',
        'rule.view' => 'ดูกฎบริษัท',
        'rule.manage' => 'แก้ไขกฎบริษัท (สาย / OT / โบนัส)',
        'bonus.view' => 'ดูสายสะสมและสรุปหักโบนัส',
    ];

    public static function allPermissions(): array
    {
        $all = self::EXTRA;
        foreach (self::MODULES as $module => $moduleLabel) {
            foreach (self::ACTIONS as $action => $actionLabel) {
                $all["{$module}.{$action}"] = "{$actionLabel}{$moduleLabel}";
            }
        }

        return $all;
    }

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $existing = Permission::where('guard_name', 'web')->pluck('name')->all();
        $new = array_values(array_diff(array_keys(self::allPermissions()), $existing));
        foreach ($new as $name) {
            Permission::create(['name' => $name, 'guard_name' => 'web']);
        }

        $org = ['department', 'position', 'site'];
        $crud = fn (array $modules) => collect($modules)
            ->flatMap(fn ($m) => collect(array_keys(self::ACTIONS))->map(fn ($a) => "{$m}.{$a}"))->all();

        // งานประจำของฝ่ายบุคคล: ดูทุกหน้า + ทำงานค้าง + แก้ข้อมูลรายคน — ไม่เห็นเงินเดือน ไม่แตะการตั้งค่า
        $hrOfficer = [
            'employee.view', 'employee.create', 'employee.update', 'employee.view_sensitive', 'employee.export', ...$crud(['warning', 'news']),
            'leave.view', 'leave.create', 'leave.approve', 'leave.manage', 'ot.view', 'ot.create', 'ot.approve', 'ot.manage',
            'adjust.view', 'adjust.create', 'adjust.approve', 'adjust.manage', 'period.view', 'period.manage', 'report.view', 'report.export',
            'attendance.view', 'attendance.process', 'bonus.view', 'deduction.view', 'deduction.manage',
        ];

        $roles = [
            'super_admin' => ['ผู้ดูแลระบบ (IT)', DataScope::ALL, array_keys(self::allPermissions())],
            // บทบาทตามแบบหน้าจอ ธ.ค. 2569 — IT ใช้ super_admin; role เดิม (hr, payroll, manager, employee) เก็บไว้แต่ไม่ใช้กับบัญชีใหม่
            'hr_officer' => ['HR Officer (เจ้าหน้าที่บุคคล)', DataScope::ALL, $hrOfficer],
            'hr_manager' => ['HR Manager (ผู้จัดการฝ่ายบุคคล)', DataScope::ALL, [
                ...$hrOfficer, 'employee.delete', ...$crud(['shift', 'holiday', 'leave_type', 'checkin_location', ...$org]), 'rule.view', 'rule.manage', 'activity.view',
            ]],
            'executive' => ['ผู้บริหาร', DataScope::ALL, ['executive.view']], // เห็นเฉพาะหน้าฝ่ายบริหาร — ไม่มีสิทธิ์ในหน้าฝ่ายบุคคล
            'hr' => ['ฝ่ายบุคคล', DataScope::ALL, [
                ...$crud(['employee', 'shift', 'holiday', 'leave_type', 'checkin_location', 'warning', 'news', ...$org]),
                'checkin.use', 'checkin.manage', 'rule.view', 'rule.manage', 'bonus.view',
                'leave.view', 'leave.create', 'leave.approve', 'leave.manage', 'ot.view', 'ot.create', 'ot.approve', 'ot.manage',
                'adjust.view', 'adjust.create', 'adjust.approve', 'adjust.manage', 'period.view', 'period.manage', 'report.view', 'report.export', 'employee.view_sensitive', 'employee.export',
                'attendance.view', 'attendance.process', 'device.view', 'user.view', 'user.create', 'user.update', 'activity.view',
            ]],
            'payroll' => ['บัญชี/เงินเดือน', DataScope::ALL, [
                'employee.view', 'employee.view_sensitive', 'employee.export', 'department.view', 'position.view', 'site.view',
                'attendance.view', 'shift.view', 'holiday.view', 'leave.view', 'leave.create', 'ot.view', 'ot.create', 'leave_type.view',
                'adjust.view', 'adjust.create', 'period.view', 'report.view', 'report.export', 'checkin.use',
                'salary.view', 'salary.manage', 'deduction.view', 'deduction.manage', 'pay_item.view', 'pay_item.create', 'pay_item.update',
                'rule.view', 'bonus.view', 'warning.view',
            ]],
            'manager' => ['ผู้จัดการ/หัวหน้างาน', DataScope::TEAM, ['employee.view', 'department.view', 'position.view', 'site.view', 'attendance.view',
                'leave.view', 'leave.create', 'leave.approve', 'ot.view', 'ot.create', 'ot.approve',
                'adjust.view', 'adjust.create', 'adjust.approve', 'report.view', 'checkin.use']],
            'employee' => ['พนักงาน', DataScope::SELF, ['employee.view', 'attendance.view', 'leave.view', 'leave.create', 'ot.view', 'ot.create', 'adjust.view', 'adjust.create', 'checkin.use']],
        ];

        foreach ($roles as $name => [$label, $scope, $permissions]) {
            $role = Role::where('name', $name)->where('guard_name', 'web')->first();
            if ($role && $name !== 'super_admin') {
                $role->givePermissionTo(array_intersect($permissions, $new));

                continue;
            }
            $role ??= Role::create(['name' => $name, 'guard_name' => 'web']);
            $role->forceFill(['label' => $label, 'data_scope' => $scope])->save();
            $role->syncPermissions($permissions);
        }
    }
}
