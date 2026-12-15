<?php

namespace App\Filament\Pages\Executive;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** ฝ่ายบริหาร · OT โฟร์แมนเทียบ OT คนงาน (จาก ADMS) รายเดือนต่อไซต์ — ชั่วโมงล้วน ไม่มีตัวเลขเงิน */
class SiteOvertime extends ExecutivePage
{
    protected static ?string $navigationLabel = 'OT โฟร์แมนเทียบคนงาน';

    protected static ?string $title = 'ฝ่ายบริหาร · OT โฟร์แมนเทียบคนงาน';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.executive.site-overtime';

    /** @return array<string, Collection<int, array>> 'Y-m' => แถวต่อไซต์ (OT คนงานมากไปน้อย) + แถวสุดท้าย "ทุกไซต์" */
    public function months(): array
    {
        $sums = ['foremen', 'foreman_ot', 'foreman_ot_approved', 'workers', 'ot_workers', 'worker_ot'];
        $derive = function (array $r) {
            $r['foreman_avg'] = $r['foremen'] ? round($r['foreman_ot'] / $r['foremen'], 1) : null;
            $r['worker_avg'] = $r['workers'] ? round($r['worker_ot'] / $r['workers'], 1) : null;
            $r['ratio'] = $r['foreman_avg'] !== null && $r['worker_avg'] ? round($r['foreman_avg'] / $r['worker_avg'], 1) : null;

            return $r;
        };

        return array_map(function (array $sites) use ($sums, $derive) {
            $rows = collect($sites)->filter(fn (array $r) => $r['foremen'] || $r['workers'])->sortByDesc('worker_ot')->values();
            $total = ['site' => 'ทุกไซต์', 'unmapped' => false, 'total' => true] + array_combine($sums, array_map(fn (string $k) => $rows->sum($k), $sums));

            return $rows->push($total)->map($derive);
        }, $this->stats()->siteOvertime(auth()->user()));
    }

    /** เวลาที่ดึงยอดคนงานจาก ADMS ครั้งล่าสุด — null = ยังไม่เคยดึง */
    public function pulledAt(): ?string
    {
        return DB::table('adms_site_ot')->max('updated_at');
    }
}
