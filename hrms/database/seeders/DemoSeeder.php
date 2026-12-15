<?php

namespace Database\Seeders;

use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OtRequest;
use App\Models\Shift;
use App\Models\Site;
use App\Models\User;
use App\Services\AttendanceProcessor;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * ข้อมูลตัวอย่างสำหรับดูหน้าตาระบบบนเครื่อง dev เท่านั้น:  php artisan migrate:fresh --seed && php artisan db:seed --class=DemoSeeder
 * ชื่อทั้งหมดเป็นชื่อสมมติ — ห้ามรันบน production
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder ใช้ได้เฉพาะเครื่อง dev');
        }

        $shift = Shift::firstOrCreate(['code' => 'DAY'], ['name' => 'กะปกติ 08:00–17:00', 'start_time' => '08:00', 'end_time' => '17:00',
            'break_start' => '12:00', 'break_end' => '13:00', 'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true]);

        $today = CarbonImmutable::today();
        $yesterday = $today->subDay()->isSunday() ? $today->subDays(2) : $today->subDay();

        $units = [
            ['D007', 'ฝ่ายทรัพยากรบุคคล', 'office', [['70011', 'นางสาว', 'พิมพ์ชนก', 'สายทอง'], ['70012', 'นาย', 'ธนากร', 'ปัญญาดี']]],
            ['D012', 'ฝ่ายก่อสร้างโครงการ Alpha', 'project', [['65005', 'นาย', 'สมชาย', 'ใจมั่น'], ['65012', 'นางสาว', 'วิไล', 'ทองดี'], ['65020', 'นาย', 'อนันต์', 'ศรีสุข'], ['65031', 'นาย', 'ชัยวัฒน์', 'มีสุข']]],
            ['D018', 'ฝ่ายก่อสร้างโครงการ Bravo', 'project', [['66003', 'นาย', 'ประเสริฐ', 'แก้วมณี'], ['66017', 'นาย', 'กมล', 'บุญเรือง'], ['66021', 'นางสาว', 'สุนีย์', 'พรหมมา'], ['66030', 'นาย', 'วีระ', 'จันทร์ดี']]],
        ];
        // [เข้า, ออก] ของเมื่อวาน / วันนี้ ต่อคน (null = ไม่สแกน)
        $pattern = [
            '70011' => [['07:48', '17:06'], ['07:51', null]], '70012' => [['08:02', '17:01'], ['07:58', null]],
            '65005' => [['07:52', '19:40'], ['07:45', null]], '65012' => [['08:27', '17:03'], ['08:21', null]],
            '65020' => [[null, null], [null, null]], '65031' => [['07:40', '17:00'], ['07:39', null]],
            '66003' => [['07:41', '17:20'], ['07:44', null]], '66017' => [['07:55', null], ['08:40', null]],
            '66021' => [[null, null], [null, null]], '66030' => [['07:58', '17:02'], [null, null]],
        ];

        $employees = collect();
        foreach ($units as [$code, $name, $type, $people]) {
            $site = Site::firstOrCreate(['code' => $type === 'project' ? $code : 'HO'], ['name' => $type === 'project' ? trim(str_replace('ฝ่ายก่อสร้างโครงการ', '', $name)) : 'สำนักงานใหญ่', 'type' => $type === 'project' ? 'site' : 'office']);
            $department = Department::firstOrCreate(['code' => $code], ['name' => $name, 'type' => $type, 'site_id' => $site->id]);
            foreach ($people as [$empCode, $prefix, $first, $last]) {
                $employees->push(Employee::firstOrCreate(['employee_code' => $empCode], [
                    'scan_pin' => $empCode, 'prefix' => $prefix, 'first_name' => $first, 'last_name' => $last,
                    'department_id' => $department->id, 'site_id' => $site->id, 'start_date' => '2021-03-01',
                ]));
            }
        }

        foreach ($pattern as $code => [$y, $t]) {
            foreach ([[$yesterday, $y], [$today, $t]] as [$date, [$in, $out]]) {
                foreach (array_filter([$in, $out]) as $time) {
                    AttendancePunch::firstOrCreate(['device_sn' => 'DEMO', 'pin' => $code, 'punched_at' => $date->format('Y-m-d')." {$time}:00"], ['source' => 'finger', 'verify_type' => 1]);
                }
            }
        }

        $byCode = $employees->keyBy('employee_code');
        OtRequest::firstOrCreate(['employee_id' => $byCode['65005']->id, 'work_date' => $yesterday->toDateString()], [
            'start_time' => '17:30', 'end_time' => '19:30', 'rate' => 1.5, 'requested_minutes' => 120, 'reason' => 'เทคอนกรีตชั้น 4',
        ])->forceFill(['status' => 'approved'])->save();

        if ($sick = LeaveType::where('code', '11')->first()) {
            LeaveRequest::firstOrCreate(['employee_id' => $byCode['65020']->id, 'start_date' => $yesterday->toDateString()], [
                'leave_type_id' => $sick->id, 'end_date' => $today->toDateString(), 'day_part' => 'full', 'days' => 2, 'reason' => 'ไข้หวัด',
            ])->forceFill(['status' => 'approved'])->save();
            LeaveRequest::firstOrCreate(['employee_id' => $byCode['66017']->id, 'start_date' => $today->addDays(8)->toDateString()], [
                'leave_type_id' => $sick->id, 'end_date' => $today->addDays(8)->toDateString(), 'day_part' => 'full', 'days' => 1, 'reason' => 'หมอนัด',
            ]);
        }

        app(AttendanceProcessor::class)->processRange($yesterday, $today);

        $admin = User::firstOrCreate(['email' => 'demo@example.test'], ['name' => 'Demo HR', 'password' => 'demo-password-1', 'is_active' => true]);
        $admin->syncRoles(['super_admin']);
        $staff = User::firstOrCreate(['email' => 'staff@example.test'], ['name' => 'สมชาย ใจมั่น', 'password' => 'demo-password-1', 'employee_id' => $byCode['65005']->id]);
        $staff->syncRoles(['employee']);
    }
}
