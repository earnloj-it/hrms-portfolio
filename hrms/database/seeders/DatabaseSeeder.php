<?php

namespace Database\Seeders;

use App\Models\Device;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    // ข้อมูลตั้งต้นที่ต้องมีทุก environment — รันซ้ำได้
    public function run(): void
    {
        $this->call([RolePermissionSeeder::class, LeaveTypeSeeder::class, LeaveReasonSeeder::class, PayItemSeeder::class]);

        Device::firstOrCreate(
            ['sn' => 'NYU7261001539'],
            ['name' => 'เครื่องทดลอง (PoC)', 'location' => 'สำนักงาน IT']
        );
    }
}
