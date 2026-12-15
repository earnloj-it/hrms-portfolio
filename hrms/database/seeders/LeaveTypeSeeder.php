<?php

namespace Database\Seeders;

use App\Models\LeaveType;
use Illuminate\Database\Seeder;

/**
 * ประเภทการลาตั้งต้น = ค่าที่ตั้งไว้ใน LegacyHR ณ 17 ก.ย. 2026 (docs/02-legacyhr-payroll-config.md ข้อ 4)
 * สร้างเฉพาะรหัสที่ยังไม่มี — ไม่ทับค่าที่ HR แก้ในระบบ
 * หมายเหตุ: LegacyHR ไม่มี ลาคลอด/ลาบวช/ลาทหาร — ให้ HR เพิ่มเองตามระเบียบบริษัท
 */
class LeaveTypeSeeder extends Seeder
{
    public function run(): void
    {
        $all = fn (int $months, float $days) => collect(['monthly', 'daily', 'lumpsum'])
            ->map(fn ($type) => ['employment_type' => $type, 'min_months' => $months, 'days' => $days])->all();

        $types = [
            ['code' => '01', 'name' => 'ลากิจได้รับค่าจ้าง', 'is_paid' => true, 'advance_days' => 3,
                'quota_rules' => [['employment_type' => 'monthly', 'min_months' => 4, 'days' => 7]]],
            ['code' => '02', 'name' => 'ลาไม่รับค่าจ้าง', 'is_paid' => false, 'advance_days' => 1, 'quota_rules' => $all(0, 5)],   // รวม 02 + 12 เป็นหมวดเดียว ปีละ 5 วัน (12 ธ.ค. 2026)
            ['code' => '03', 'name' => 'ลาป่วยมีใบรับรองแพทย์', 'is_paid' => true, 'retro_days' => 7, 'max_consecutive_days' => 30,
                'requires_attachment' => true, 'quota_rules' => $all(0, 30)],
            ['code' => '06', 'name' => 'ลาพักร้อน', 'is_paid' => true, 'advance_days' => 7,
                'quota_rules' => collect([12 => 6, 60 => 7, 72 => 8, 84 => 9, 96 => 10])
                    ->map(fn ($days, $months) => ['employment_type' => 'monthly', 'min_months' => $months, 'days' => $days])->values()->all()],
            ['code' => '07', 'name' => 'ลาป่วยไม่ได้รับค่าจ้าง', 'is_active' => false, 'is_paid' => false, 'retro_days' => 7, 'max_consecutive_days' => 30,
                'quota_rules' => $all(0, 30)],
            ['code' => '10', 'name' => 'ลากิจฉุกเฉิน', 'is_paid' => true, 'retro_days' => 1, 'max_consecutive_days' => 1, 'shares' => '01'],
            ['code' => '11', 'name' => 'ลาป่วยไม่มีใบรับรองแพทย์', 'is_paid' => true, 'retro_days' => 7, 'quota_rules' => $all(0, 30)],
            ['code' => '12', 'name' => 'ลากิจฉุกเฉินไม่ได้รับค่าจ้าง', 'is_active' => false, 'is_paid' => false, 'retro_days' => 1,
                'quota_rules' => [
                    ['employment_type' => 'monthly', 'min_months' => 0, 'days' => 7],
                    ['employment_type' => 'daily', 'min_months' => 0, 'days' => 7],
                ]],
        ];

        foreach ($types as $type) {
            $shares = $type['shares'] ?? null;
            unset($type['shares']);

            LeaveType::firstOrCreate(['code' => $type['code']], $type + [
                'shares_quota_with_id' => $shares ? LeaveType::where('code', $shares)->value('id') : null,
            ]);
        }
    }
}
