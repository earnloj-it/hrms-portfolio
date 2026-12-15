<?php

namespace App\Support;

use App\Models\PayPeriod;
use Carbon\CarbonImmutable;

/** ข้อความวันที่แบบไทย (พ.ศ.) ของตัวเลือกวันที่ — ต้องตรงกับ get text() ใน resources/js/pb-date.js */
final class ThaiDate
{
    public const SHORT = [1 => 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

    private const DAYS = ['อาทิตย์', 'จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์'];

    public static function label(string $mode, mixed $value): string
    {
        if ($mode === 'range') {
            return self::range($value['from'] ?? null, $value['until'] ?? null);
        }
        if (blank($value)) {
            return 'ทั้งหมด';
        }

        return match ($mode) {
            'year' => 'ปี '.((int) $value + 543),
            'month' => PayPeriod::THAI_MONTHS[(int) substr((string) $value, 5, 2)].' '.((int) substr((string) $value, 0, 4) + 543),
            default => self::DAYS[CarbonImmutable::parse($value)->dayOfWeek].' '.self::day(CarbonImmutable::parse($value)),
        };
    }

    public static function day(CarbonImmutable $date, bool $year = true): string
    {
        return $date->day.' '.self::SHORT[$date->month].($year ? ' '.($date->year + 543) : '');
    }

    private static function range(?string $from, ?string $until): string
    {
        $from = $from ? CarbonImmutable::parse($from) : null;
        $until = $until ? CarbonImmutable::parse($until) : null;

        return match (true) {
            ! $from && ! $until => 'ทุกวัน',
            ! $until => 'ตั้งแต่ '.self::day($from),
            ! $from => 'ถึง '.self::day($until),
            $from->isSameDay($until) => self::day($from),
            $from->isSameMonth($until) => $from->day.' – '.self::day($until),
            default => self::day($from, $from->year !== $until->year).' – '.self::day($until),
        };
    }
}
