<?php

namespace App\Filament\Pages\Executive;

use App\Services\ExecutiveStats;
use Illuminate\Support\Collection;

/** ฝ่ายบริหาร · คนที่ต้องดูแล — มาสายบ่อย / ลาไม่วางแผน (Bradford Factor) / ทำงานหนักเกินไป; คะแนนเสี่ยงลาออกยังไม่คิด (รอข้อมูลครบ) */
class People extends ExecutivePage
{
    public const OT_BUCKETS = ['0–10 ชม.' => 10, '10–20' => 20, '20–30' => 30, '30–36' => ExecutiveStats::OT_WEEK_CAP, 'เกิน 36' => INF];

    /** สาย 9 ครั้งขึ้นไปใน 3 เดือน = มาสายบ่อย; Bradford ≥ 51 หัวหน้าพูดคุย, ≥ 201 HR ร่วม */
    public const OFTEN_LATE = 9;

    public const BRADFORD = [51, 201];

    protected static ?string $navigationLabel = 'คนที่ต้องดูแล';

    protected static ?string $title = 'ฝ่ายบริหาร · คนที่ต้องดูแล';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.executive.people';

    /** @return array<string, int> จำนวนคนตามช่วงชั่วโมง OT ของ 7 วันล่าสุด */
    public function histogram(Collection $rows): array
    {
        $low = -1;

        return collect(self::OT_BUCKETS)->map(function (float|int $high) use ($rows, &$low) {
            $count = $rows->filter(fn (array $r) => $r['hours'] > $low && $r['hours'] <= $high)->count();
            $low = $high;

            return $count;
        })->all();
    }
}
