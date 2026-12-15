<?php

namespace App\Services;

use App\Models\AttendancePunch;
use App\Models\CheckinLocation;
use App\Models\Employee;
use App\Models\EmployeeDevice;
use App\Support\PunchNotices;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * ลงเวลาผ่าน GPS — เซิร์ฟเวอร์ตัดสินเองทั้งหมด ไม่เชื่อผลจากฝั่งมือถือ:
 *  - เวลา = เวลา server (ไม่ใช้นาฬิกาเครื่อง) · ระยะทางคำนวณฝั่ง server (Haversine) · ต้องอยู่ในรัศมีของจุดที่ตัวเองมีสิทธิ์
 *  - ความแม่นยำ GPS แย่เกินกำหนด = ปฏิเสธ (กันปักหมุดมั่ว/สัญญาณในอาคาร) · 1 คน 1 เครื่องที่อนุมัติแล้ว
 *  - ยืนยันตัว: สแกนใบหน้าเทียบกับที่บันทึกไว้ (FaceService) เมื่อเปิดใช้ ไม่งั้นบังคับ selfie ให้ HR ตรวจด้วยตา
 *  - เคสน่าสงสัย (accuracy ต่ำ, ย้ายจุดเร็วผิดปกติ) ไม่บล็อก แต่ติดธงให้ HR ตรวจ
 * เบราว์เซอร์ตรวจ mock location ไม่ได้ — selfie + ผูกเครื่อง + ธง คือชั้นป้องกันที่ทำได้จริง
 */
class GpsCheckinService
{
    public function __construct(private AttendanceProcessor $processor, private FaceService $faces) {}

    /** หา/ลงทะเบียนเครื่องจาก token ใน cookie — เครื่องแรกของพนักงานอนุมัติอัตโนมัติ เครื่องถัดไปต้องรอ HR */
    public function resolveDevice(Employee $employee, string $token, ?string $userAgent): EmployeeDevice
    {
        $hash = hash('sha256', $token);
        $device = EmployeeDevice::where('token_hash', $hash)->first();

        if ($device && $device->employee_id !== $employee->id) {
            throw new RuntimeException('เครื่องนี้ผูกกับพนักงานคนอื่นอยู่ — ใช้ลงเวลาแทนกันไม่ได้');
        }
        if ($device) {
            return $device;
        }

        $isFirst = ! EmployeeDevice::where('employee_id', $employee->id)->whereIn('status', ['approved', 'pending'])->exists();
        $device = EmployeeDevice::create([
            'employee_id' => $employee->id,
            'token_hash' => $hash,
            'label' => self::deviceLabel($userAgent),
            'status' => 'pending',
        ]);
        if ($isFirst) {
            $device->approve();
        }

        return $device;
    }

    /** @return array{location: ?CheckinLocation, distance: ?int} จุดที่ใกล้ที่สุดในบรรดาจุดที่มีสิทธิ์ */
    public function nearest(Employee $employee, float $latitude, float $longitude): array
    {
        $best = ['location' => null, 'distance' => null];
        foreach (CheckinLocation::allowedFor($employee)->get() as $location) {
            $distance = $location->distanceTo($latitude, $longitude);
            if ($best['distance'] === null || $distance < $best['distance']) {
                $best = ['location' => $location, 'distance' => $distance];
            }
        }

        return $best;
    }

    /** @throws RuntimeException ข้อความภาษาไทยสำหรับแสดงให้พนักงาน */
    public function checkIn(Employee $employee, EmployeeDevice $device, string $direction, float $latitude, float $longitude, float $accuracy, ?UploadedFile $selfie, ?string $ip): AttendancePunch
    {
        if (! $employee->scan_pin) {
            throw new RuntimeException('ยังไม่มีรหัสลงเวลา (PIN) — ติดต่อ HR');
        }
        if (! $device->isApproved()) {
            throw new RuntimeException($device->status === 'pending'
                ? 'เครื่องนี้ยังไม่ได้รับอนุมัติ — แจ้ง HR ให้อนุมัติการเปลี่ยนเครื่องก่อน'
                : 'เครื่องนี้ถูกยกเลิกสิทธิ์ลงเวลาแล้ว — ติดต่อ HR');
        }
        if (abs($latitude) > 90 || abs($longitude) > 180 || $accuracy <= 0) {
            throw new RuntimeException('อ่านพิกัดไม่ได้ — เปิด GPS แล้วลองใหม่');
        }
        if ($accuracy > config('hr.gps.max_accuracy_m')) {
            throw new RuntimeException('สัญญาณ GPS ไม่แม่นพอ (±'.round($accuracy).' ม.) — ออกไปที่โล่งแล้วลองใหม่');
        }
        $face = FaceService::enabled();
        if (($face || config('hr.gps.require_selfie')) && ! $selfie) {
            throw new RuntimeException($face ? 'ยังไม่ได้ภาพใบหน้า เปิดกล้องแล้วลองใหม่' : 'กรุณาถ่ายรูปตัวเองก่อนลงเวลา');
        }

        ['location' => $location, 'distance' => $distance] = $this->nearest($employee, $latitude, $longitude);
        if (! $location) {
            throw new RuntimeException('ยังไม่มีจุดลงเวลาที่คุณมีสิทธิ์ — ติดต่อ HR');
        }
        if ($distance > $location->radius_m) {
            throw new RuntimeException("อยู่นอกพื้นที่ลงเวลา — ห่างจาก \"{$location->name}\" {$distance} ม. (รัศมี {$location->radius_m} ม.)");
        }

        $now = CarbonImmutable::now();
        $last = AttendancePunch::where('pin', $employee->scan_pin)->latest('punched_at')->first();
        if ($last && CarbonImmutable::parse($last->punched_at)->diffInSeconds($now) < 60) {
            throw new RuntimeException('เพิ่งลงเวลาไปเมื่อสักครู่ — ไม่ต้องกดซ้ำ');
        }

        // สแกนใบหน้าเป็นด่านสุดท้าย (เรียกบริการภายนอก) — เทียบผ่านแล้วไม่เก็บรูป เก็บแค่ระยะห่าง · โหมดทดลองไม่ได้เทียบ (null) จึงยังเก็บรูปไว้เป็นหลักฐาน
        $faceDistance = $face ? $this->faces->verify($employee, $selfie) : null;

        $punch = AttendancePunch::create([
            'source' => 'gps',
            'device_sn' => null,
            'pin' => $employee->scan_pin,
            'punched_at' => $now->format('Y-m-d H:i:s'),
            'status' => $direction === 'out' ? 1 : 0,
            'checkin_location_id' => $location->id,
            'employee_device_id' => $device->id,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'accuracy_m' => (int) round($accuracy),
            'distance_m' => $distance,
            'face_distance' => $faceDistance,
            'selfie_path' => $faceDistance !== null ? null : $selfie?->storeAs('checkin-selfies/'.$now->format('Y/m'), $employee->id.'-'.$now->format('Ymd-His').'-'.Str::random(6).'.jpg', 'local'),
            'ip' => $ip,
            'flag_reason' => $this->suspicion($last, $latitude, $longitude, $accuracy, $now),
        ]);

        $device->update(['last_used_at' => $now]);
        $this->processor->processRange($now, $now, collect([$employee]));
        PunchNotices::success($employee, $punch, $location->name);

        return $punch;
    }

    private function suspicion(?AttendancePunch $last, float $latitude, float $longitude, float $accuracy, CarbonImmutable $now): ?string
    {
        $reasons = [];

        if ($accuracy > config('hr.gps.flag_accuracy_m')) {
            $reasons[] = 'GPS แม่นยำต่ำ ±'.round($accuracy).' ม.';
        }

        // ครั้งก่อนเป็น GPS เหมือนกัน: ความเร็วเดินทางเกิน 150 กม./ชม. = น่าจะปลอมพิกัด
        if ($last?->latitude !== null) {
            $hours = max(CarbonImmutable::parse($last->punched_at)->diffInSeconds($now) / 3600, 1 / 3600);
            $km = (new CheckinLocation(['latitude' => $last->latitude, 'longitude' => $last->longitude]))->distanceTo($latitude, $longitude) / 1000;
            if ($km > 2 && $km / $hours > 150) {
                $reasons[] = 'ย้ายตำแหน่ง '.round($km, 1).' กม. ในเวลาสั้นผิดปกติ';
            }
        }

        return $reasons ? implode(' · ', $reasons) : null;
    }

    public static function deviceLabel(?string $userAgent): string
    {
        $ua = (string) $userAgent;
        $os = match (true) {
            str_contains($ua, 'iPhone') => 'iPhone',
            str_contains($ua, 'iPad') => 'iPad',
            (bool) preg_match('/Android [\d.]+; ([^;)]+)/', $ua, $m) => 'Android '.trim($m[1]),
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows PC',
            str_contains($ua, 'Macintosh') => 'Mac',
            default => 'ไม่ทราบรุ่น',
        };
        $browser = match (true) {
            str_contains($ua, 'Line/') => 'LINE',
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            str_contains($ua, 'Firefox/') => 'Firefox',
            default => '',
        };

        return trim("{$os} {$browser}");
    }
}
