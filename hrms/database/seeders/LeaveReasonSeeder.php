<?php

namespace Database\Seeders;

use App\Models\LeaveReason;
use App\Models\LeaveRelative;
use Illuminate\Database\Seeder;

/**
 * รายการ Drop-down เหตุผลลากิจ/ลากิจฉุกเฉินตั้งต้น (ข้อกำหนด 3.5) = เหตุที่ระเบียบบริษัทข้อ 5.4.1 และ 5.4.2 ระบุไว้
 * สร้างเฉพาะรหัสที่ยังไม่มี — ไม่ทับค่าที่แก้ในฐานข้อมูล
 * shortcut: รหัส/คู่ที่อนุญาต/หลักฐานเป็นฉบับร่างจากระเบียบ, แก้ให้ตรงเมื่อได้เอกสาร "เกณฑ์การลากิจและรายการ Drop-down เหตุผลการลา" (K09–K10, F01–F02, P07–P10 ยังไม่มี)
 */
class LeaveReasonSeeder extends Seeder
{
    public function run(): void
    {
        $relatives = collect(['P01' => 'ตนเอง', 'P02' => 'บิดา', 'P03' => 'มารดา', 'P04' => 'คู่สมรสหรือคู่ชีวิต', 'P05' => 'บุตร', 'P06' => 'พี่น้อง'])
            ->map(fn (string $name, string $code) => LeaveRelative::firstOrCreate(['code' => $code], ['name' => $name])->id);
        $self = ['P01'];
        $family = ['P02', 'P03', 'P04', 'P05', 'P06'];

        // [ชื่อสาเหตุ, ผู้เกี่ยวข้องที่เลือกคู่ได้, วันสูงสุดต่อครั้ง] — ลากิจครั้งละไม่เกิน 2 วัน (ระเบียบ 5.4.1)
        $reasons = [
            'K01' => ['ติดต่อราชการ: บัตรประชาชน/งานทะเบียนบ้าน', $self, 2],
            'K02' => ['ต่ออายุใบอนุญาตขับขี่ที่ขนส่ง', $self, 2],
            'K03' => ['ทำหนังสือเดินทาง', $self, 2],
            'K04' => ['จดทะเบียนสมรส', $self, 2],
            'K05' => ['งานอุปสมบท', [...$self, ...$family], 2],
            'K06' => ['งานศพบุคคลในครอบครัว', $family, 2],
            'K07' => ['ทำธุรกรรมกับธนาคาร', $self, 2],
            'K08' => ['มอบตัว/ปฐมนิเทศบุตรเข้าโรงเรียน', ['P05'], 2],
            'E01' => ['รถเสีย ยางแตก ยางรั่ว', $self, null],
            'E02' => ['กระเป๋าสตางค์หรือเอกสารสูญหาย', $self, null],
            'E03' => ['ฝนตกหนัก น้ำท่วม', $self, null],
            'E04' => ['อุบัติเหตุรถเฉี่ยวชน', $self, null],
            'E05' => ['บุตรป่วยกะทันหัน', ['P05'], null],
            'E06' => ['บุคคลในครอบครัวประสบอุบัติเหตุหรือเสียชีวิต', $family, null],
        ];

        foreach ($reasons as $code => [$name, $allowed, $maxDays]) {
            $reason = LeaveReason::firstOrCreate(['code' => $code], ['name' => $name, 'max_days' => $maxDays, 'is_regulation' => true, 'requires_attachment' => $code === 'K08']);
            if ($reason->wasRecentlyCreated) {
                $reason->relatives()->sync($relatives->only($allowed)->values());
            }
        }
    }
}
