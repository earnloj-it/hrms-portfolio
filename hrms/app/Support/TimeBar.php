<?php

namespace App\Support;

use App\Models\AttendanceDay;
use App\Models\Shift;
use Carbon\CarbonInterface;

/**
 * แปลงสรุปเวลา 1 วันของ 1 คน → ส่วนของแท่งบนแกนเวลา 06:00–20:00 (ดู DESIGN.md › TimeBar)
 * คืนตำแหน่งเป็น % ของแกน เพื่อให้ Blade วางด้วย left/width ได้ตรง ๆ
 */
class TimeBar
{
    public const AXIS_START = 6 * 60;   // 06:00

    public const AXIS_END = 20 * 60;    // 20:00

    /** @return array{shift: ?array, segments: array<int, array{type: string, left: float, width: float}>, now: ?float, label: string} */
    public static function for(?AttendanceDay $day, ?Shift $shift, ?CarbonInterface $now = null): array
    {
        $shiftStart = $shift ? self::minutes($shift->start_time) : null;
        $shiftEnd = $shift ? self::minutes($shift->end_time) : null;
        $isWorkday = ! $day || $day->day_type === 'workday';

        $result = [
            'shift' => $shift && $isWorkday ? self::span($shiftStart, $shiftEnd) : null,
            'segments' => [],
            'now' => null,
            'label' => 'ไม่มีข้อมูล',
        ];

        $isToday = $now && $day && $day->work_date->isSameDay($now);
        if ($now && (! $day || $isToday)) {
            $nowMinutes = $now->hour * 60 + $now->minute;
            $result['now'] = $nowMinutes >= self::AXIS_START && $nowMinutes <= self::AXIS_END ? self::pos($nowMinutes) : null;
        }
        if (! $day) {
            return $result;
        }

        $in = $day->first_in ? $day->first_in->hour * 60 + $day->first_in->minute : null;
        $out = $day->last_out ? $day->last_out->hour * 60 + $day->last_out->minute : null;

        // ลา: กรอบประตลอดช่วงกะ (ครึ่งวัน = ครึ่งแรก/ครึ่งหลังของกะ)
        if ($day->leave_days > 0 && $shiftStart !== null) {
            $mid = intdiv($shiftStart + $shiftEnd, 2);
            [$from, $to] = $day->leave_days >= 1 ? [$shiftStart, $shiftEnd] : ($in !== null && $in > $mid - 60 ? [$shiftStart, $mid] : [$mid, $shiftEnd]);
            $result['segments'][] = ['type' => 'leave'] + self::span($from, $to);
        }

        if ($in !== null && $out === null) {
            if ($isToday && $now) {
                // ยังทำงานอยู่: แท่งยาวถึงตอนนี้ ปลายไล่จาง
                $result['segments'] = array_merge($result['segments'], self::workSegments($in, max($in + 5, $now->hour * 60 + $now->minute), $shiftStart, $shiftEnd, $day, open: true));
            } else {
                $result['segments'][] = ['type' => 'single'] + self::span($in, $in + 4);
            }
        } elseif ($in !== null) {
            $result['segments'] = array_merge($result['segments'], self::workSegments($in, $out, $shiftStart, $shiftEnd, $day));
        }

        $result['label'] = self::label($day);

        return $result;
    }

    private static function workSegments(int $in, int $out, ?int $shiftStart, ?int $shiftEnd, AttendanceDay $day, bool $open = false): array
    {
        $segments = [];
        $workFrom = $in;

        if ($day->late_minutes > 0 && $shiftStart !== null && $in > $shiftStart) {
            $segments[] = ['type' => 'late'] + self::span($shiftStart, $in);
        }

        // OT ที่อนุมัติแล้ว: ส่วนหลังเลิกกะวาดเป็นแท่งกรมท่า (ประมาณจากยอดนาที OT ของวัน)
        $workTo = $out;
        if ($day->ot_minutes > 0 && $shiftEnd !== null && $out > $shiftEnd) {
            $otFrom = max($shiftEnd, $out - $day->ot_minutes);
            $segments[] = ['type' => 'ot'] + self::span($otFrom, $out);
            $workTo = $otFrom;
        }

        if ($workTo > $workFrom) {
            $segments[] = ['type' => $open ? 'now' : 'work'] + self::span($workFrom, $workTo);
        }

        return $segments;
    }

    private static function label(AttendanceDay $day): string
    {
        $parts = [AttendanceDay::STATUSES[$day->status] ?? $day->status];
        if ($day->first_in) {
            $parts[] = 'เข้า '.$day->first_in->format('H:i');
        }
        if ($day->last_out) {
            $parts[] = 'ออก '.$day->last_out->format('H:i');
        }
        if ($day->late_minutes) {
            $parts[] = "สาย {$day->late_minutes} นาที";
        }
        if ($day->ot_minutes) {
            $parts[] = 'OT '.self::hhmm($day->ot_minutes);
        }

        return implode(' · ', $parts);
    }

    public static function hhmm(int $minutes): string
    {
        return sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /** @return array{left: float, width: float} */
    private static function span(int $from, int $to): array
    {
        $from = max(self::AXIS_START, min(self::AXIS_END, $from));
        $to = max(self::AXIS_START, min(self::AXIS_END, $to));

        return ['left' => self::pos($from), 'width' => round(max(0, $to - $from) / (self::AXIS_END - self::AXIS_START) * 100, 2)];
    }

    private static function pos(int $minutes): float
    {
        return round(($minutes - self::AXIS_START) / (self::AXIS_END - self::AXIS_START) * 100, 2);
    }

    private static function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time));

        return $h * 60 + $m;
    }
}
