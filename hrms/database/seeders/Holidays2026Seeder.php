<?php

namespace Database\Seeders;

use App\Models\Holiday;
use Illuminate\Database\Seeder;

/**
 * วันหยุดบริษัทปี 2026 (พ.ศ. 2569) — ตามที่ตั้งไว้ใน LegacyHR › ตั้งค่า › ตั้งค่าวันหยุดนักขัตฤกษ์ (อ่านเมื่อ 1 ธ.ค. 2026)
 * รันเอง: php artisan db:seed --class=Holidays2026Seeder  (สร้างเฉพาะวันที่ยังไม่มี — ไม่ทับที่ HR แก้)
 */
class Holidays2026Seeder extends Seeder
{
    public const DAYS = [
        '2026-01-01' => ['วันขึ้นปีใหม่', 'public'],
        '2026-01-02' => ['วันหยุดทำการเพิ่มเป็นกรณีพิเศษ', 'public'],
        '2026-01-03' => ['วันหยุดปีใหม่', 'company'],
        '2026-03-03' => ['วันมาฆบูชา', 'public'],
        '2026-04-13' => ['วันสงกรานต์', 'public'],
        '2026-04-14' => ['วันสงกรานต์', 'public'],
        '2026-04-15' => ['วันหยุดสงกรานต์', 'public'],
        '2026-04-16' => ['วันหยุดสงกรานต์', 'company'],
        '2026-04-17' => ['วันหยุดสงกรานต์', 'company'],
        '2026-05-01' => ['วันแรงงานแห่งชาติ', 'public'],
        '2026-07-29' => ['วันอาสาฬหบูชา', 'public'],
        '2026-07-30' => ['วันเข้าพรรษา', 'public'],
        '2026-08-08' => ['กิจกรรม Outing', 'company'],
        '2026-08-12' => ['วันแม่แห่งชาติ', 'public'],
        '2026-10-26' => ['วันออกพรรษา', 'company'],
        '2026-12-05' => ['วันพ่อแห่งชาติ', 'public'],
        '2026-12-30' => ['วันสิ้นปี', 'company'],
        '2026-12-31' => ['วันสิ้นปี', 'public'],
    ];

    public function run(): void
    {
        foreach (self::DAYS as $date => [$name, $type]) {
            if (! Holiday::whereDate('date', $date)->exists()) {
                Holiday::create(['date' => $date, 'name' => $name, 'type' => $type]);
            }
        }
    }
}
