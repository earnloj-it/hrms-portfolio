<?php

namespace App\Services;

use App\Legacyhr\BridgeController;
use App\Legacyhr\SyncRun;
use App\Models\AttendancePunch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * ข้อมูลของ dashboard "รายงานเช้า": ใครมา/สาย/ลา/ยังไม่สแกน ในขอบเขตข้อมูลของผู้ดู — อ่านจาก ScanSheet (สแกนจริงในระบบ)
 * ไม่ว่าสแกนจะมาจากเส้นดึง LegacyHR หรือเครื่องสแกนที่ชี้เข้าระบบนี้ ใช้ทางเดียวกัน
 * วันนี้ยังไม่มีสแกนเลย (ก่อนรอบดึง) → แสดงวันล่าสุดที่มีข้อมูลไม่เกิน STALE_DAYS วัน โดยหน้าจอต้องบอกว่าเป็นวันไหน
 */
class DailyBoard
{
    private const STALE_DAYS = 7;

    private const OFFICE = ['D002', 'D003', 'D004', 'D005', 'D006', 'D007', 'D008'];

    private const STATUS = ['late' => 'late', 'none' => 'absent', 'leave' => 'leave', 'off' => 'off', 'notyet' => 'notyet', 'nodata' => 'notyet', 'unused' => 'unused'];

    public function __construct(private ScanSheet $sheet) {}

    /**
     * @return array{source: string, date: CarbonImmutable, is_today: bool, as_of: CarbonImmutable, totals: array<string, int>,
     *     notes: array<int, string>, people: Collection, departments: Collection}
     */
    public function for(User $user): array
    {
        $today = CarbonImmutable::today();
        $last = AttendancePunch::whereBetween('punched_at', [$today->subDays(self::STALE_DAYS), $today->endOfDay()])->max('punched_at');
        $date = $last ? CarbonImmutable::parse($last)->startOfDay() : $today;
        // live = มีสแกนจากเครื่องที่ส่งตรง/GPS — ณ เวลาที่ข้อมูลล่าสุดถึง server (เครื่องที่ดึงเป็นรอบไม่ได้สดทุกนาที)
        $arrived = AttendancePunch::where('source', '!=', 'legacyhr')->whereBetween('punched_at', [$date, $date->endOfDay()])->max('created_at');
        $live = $arrived !== null;
        $sync = SyncRun::where('part', 'scans')->where('ok', true)->latest('id')->first();

        $people = $this->sheet->rows($user, $date, $date)->toBase()->map(function (array $row) use ($date) {
            $day = $row['days'][$date->toDateString()];

            return [
                'employee_id' => $row['employee']->id,
                'code' => $row['employee']->employee_code,
                'name' => $row['name'],
                'department' => $row['department'],
                'status' => in_array('late', $day['flags'], true) ? 'late' : (self::STATUS[$day['status']] ?? 'ontime'),
                'wait' => $day['text'] === 'รอข้อมูลจาก LegacyHR',
                'offwork' => $day['status'] === 'offwork',
                'time' => $day['scans'][0] ?? null,
                'late' => $day['late'] ?: null,
                'leave' => $day['leave_name'] ?? ($day['status'] === 'leave' ? $day['text'] : null),
            ];
        });
        $unused = $people->where('status', 'unused')->count();
        $active = $people->count();
        $people = $people->where('status', '!=', 'unused')->values();

        $count = fn (Collection $rows) => collect(['ontime', 'late', 'leave', 'absent', 'notyet', 'off'])
            ->mapWithKeys(fn (string $status) => [$status => $rows->where('status', $status)->count()])->all();
        $order = array_flip(['absent', 'late', 'leave', 'notyet', 'ontime', 'off']);
        // ผู้ใช้กำหนด: D002–D008 แสดงรวมเป็นแถวเดียว "ออฟฟิศ" และอยู่บนสุด
        $departments = $people->groupBy(fn (array $p) => in_array(substr($p['department'], 0, 4), self::OFFICE, true) ? 'ออฟฟิศ' : $p['department'])
            ->map(fn (Collection $rows, string $name) => [
            'name' => $name,
            ...$count($rows),
            'came' => $rows->whereIn('status', ['ontime', 'late'])->count(),
            'total' => $rows->where('status', '!=', 'off')->count(),
            'first' => $rows->pluck('time')->filter()->min(),
            'people' => $rows->sortBy(fn (array $person) => $order[$person['status']].($person['time'] ?? '99:99').$person['code'])->values(),
        ])->sortBy(fn (array $row) => $row['name'] === 'ออฟฟิศ' ? '' : $row['name'])   // เรียงตามรหัส แต่แสดงแค่ชื่อ (ผู้ใช้ขอ)
            ->map(fn (array $row) => ['name' => preg_replace('/^D\d+\s+/', '', $row['name'])] + $row)->values();

        $counts = $count($people);
        $offwork = $people->where('offwork', true)->count();

        return [
            'source' => $live ? 'live' : 'legacyhr',
            'date' => $date,
            'is_today' => $date->isToday(),
            'as_of' => match (true) {
                $live => CarbonImmutable::parse($arrived),
                $sync && $date->isToday() => CarbonImmutable::parse($sync->created_at),
                default => CarbonImmutable::now(),
            },
            // หน้าสด แต่คนไซต์ยังมาจาก LegacyHR — บอกด้วยว่ารอบดึงล่าสุดเมื่อไร
            'synced_at' => $live && $sync && BridgeController::enabled() ? CarbonImmutable::parse($sync->created_at) : null,
            'totals' => [
                ...$counts,
                'came' => $counts['ontime'] + $counts['late'],
                'active' => $active,
                // ต้องเข้างาน = ทุกคนที่ไม่หยุด ไม่รวมคนที่มาทั้งที่เป็นวันหยุดของตัวเอง
                'expected' => $people->where('status', '!=', 'off')->where('offwork', false)->count(),
            ],
            'notes' => array_values(array_filter([
                ($wait = $people->where('wait', true)->count()) ? "อีก {$wait} คนสแกนผ่าน LegacyHR — จะขึ้นหลังรอบดึงประมาณ 09:25 น." : null,
                $offwork ? "รวม {$offwork} คนที่มาทำงานในวันหยุดของตัวเอง" : null,
                $unused ? "ไม่รวม {$unused} คนที่ไม่ได้ใช้เครื่องสแกน" : null,
            ])),
            'people' => $people,
            'departments' => $departments,
        ];
    }
}
