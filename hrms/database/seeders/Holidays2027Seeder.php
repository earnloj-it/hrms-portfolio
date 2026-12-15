<?php

namespace Database\Seeders;

use App\Models\Holiday;
use Illuminate\Database\Seeder;

/**
 * วันหยุดประจำปี 2027 (พ.ศ. 2570) ตามประกาศบริษัท 2 ฉบับ
 *   สำนักงาน HR.007.11-2569 (21 วัน) · หน้างาน HR.008.11-2569 (42 วัน = วันประเพณี 19 + วันหยุดหลังจ่ายค่าแรง 23)
 * calendar: null = ใช้ทั้งสองปฏิทิน · ก.พ. 21 ไซต์งานนับเป็นวันหยุดหลังจ่ายค่าแรงด้วย (ตรงวันมาฆบูชา)
 * รันเอง: php artisan db:seed --class=Holidays2027Seeder  (สร้างเฉพาะวันที่ยังไม่มี — ไม่ทับที่ HR แก้)
 */
class Holidays2027Seeder extends Seeder
{
    private const PAYDAY = 'วันหยุดหลังจ่ายค่าแรง';

    public const DAYS = [
        '2027-01-01' => ['วันขึ้นปีใหม่', 'public', null],
        '2027-01-02' => ['วันขึ้นปีใหม่', 'public', null],
        '2027-01-03' => ['วันขึ้นปีใหม่', 'public', null],
        '2027-01-08' => ['วันจ่ายค่าแรง (งวด 16–31 ธ.ค. 69)', 'payday', 'site'],
        '2027-01-24' => [self::PAYDAY, 'payday', 'site'],
        '2027-02-07' => [self::PAYDAY, 'payday', 'site'],
        '2027-02-21' => ['วันมาฆบูชา', 'public', null],
        '2027-03-07' => [self::PAYDAY, 'payday', 'site'],
        '2027-03-21' => [self::PAYDAY, 'payday', 'site'],
        '2027-04-11' => [self::PAYDAY, 'payday', 'site'],
        '2027-04-13' => ['วันสงกรานต์', 'public', null],
        '2027-04-14' => ['วันสงกรานต์', 'public', null],
        '2027-04-15' => ['วันสงกรานต์', 'public', null],
        '2027-04-16' => ['วันสงกรานต์', 'public', null],
        '2027-04-17' => ['วันสงกรานต์', 'public', null],
        '2027-04-25' => [self::PAYDAY, 'payday', 'site'],
        '2027-05-01' => ['วันแรงงานแห่งชาติ', 'public', null],
        '2027-05-09' => [self::PAYDAY, 'payday', 'site'],
        '2027-05-20' => ['วันวิสาขบูชา', 'public', null],
        '2027-05-23' => [self::PAYDAY, 'payday', 'site'],
        '2027-06-06' => [self::PAYDAY, 'payday', 'site'],
        '2027-06-27' => [self::PAYDAY, 'payday', 'site'],
        '2027-07-11' => [self::PAYDAY, 'payday', 'site'],
        '2027-07-18' => ['วันอาสาฬหบูชา', 'public', null],
        '2027-07-19' => ['วันเข้าพรรษา', 'public', null],
        '2027-07-25' => [self::PAYDAY, 'payday', 'site'],
        '2027-08-08' => [self::PAYDAY, 'payday', 'site'],
        '2027-08-12' => ['วันแม่แห่งชาติ', 'public', null],
        '2027-08-22' => [self::PAYDAY, 'payday', 'site'],
        '2027-09-12' => [self::PAYDAY, 'payday', 'site'],
        '2027-09-26' => [self::PAYDAY, 'payday', 'site'],
        '2027-09-30' => ['วันสารทเดือนสิบ', 'public', null],
        '2027-10-10' => [self::PAYDAY, 'payday', 'site'],
        '2027-10-15' => ['วันออกพรรษา', 'public', null],
        '2027-10-23' => ['วันปิยมหาราช', 'public', 'office'],
        '2027-10-24' => [self::PAYDAY, 'payday', 'site'],
        '2027-11-07' => [self::PAYDAY, 'payday', 'site'],
        '2027-11-13' => ['วันลอยกระทง', 'public', null],
        '2027-11-21' => [self::PAYDAY, 'payday', 'site'],
        '2027-12-05' => ['วันพ่อแห่งชาติ', 'public', 'office'],
        '2027-12-12' => [self::PAYDAY, 'payday', 'site'],
        '2027-12-26' => [self::PAYDAY, 'payday', 'site'],
        '2027-12-30' => ['วันสิ้นปี', 'public', null],
        '2027-12-31' => ['วันสิ้นปี', 'public', null],
    ];

    public function run(): void
    {
        foreach (self::DAYS as $date => [$name, $type, $calendar]) {
            if (! Holiday::whereDate('date', $date)->exists()) {
                Holiday::create(['date' => $date, 'name' => $name, 'type' => $type, 'calendar' => $calendar]);
            }
        }
    }
}
