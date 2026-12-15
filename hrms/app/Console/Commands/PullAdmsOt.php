<?php

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * ดึงยอด OT คนงานรายเดือนต่อไซต์จาก ADMS (GET /api/hr/worker-ot) ลงตาราง adms_site_ot
 * รันทุกคืน 2 เดือนล่าสุด (แอดมินค่าแรงแก้ย้อนได้); ย้อนหลังทั้งปี: php artisan hr:pull-adms-ot --months=12
 */
class PullAdmsOt extends Command
{
    protected $signature = 'hr:pull-adms-ot {--months=2 : จำนวนเดือนย้อนหลังนับจากเดือนนี้}';

    protected $description = 'ดึงยอด OT คนงานรายเดือนต่อไซต์จาก ADMS';

    public function handle(): int
    {
        if (! config('hr.adms_url') || ! config('hr.adms_ot_token')) {
            $this->warn('ยังไม่ตั้ง ADMS_URL / ADMS_OT_TOKEN — ไม่ดึง');

            return self::SUCCESS;
        }
        $failed = 0;
        for ($i = 0; $i < max(1, (int) $this->option('months')); $i++) {
            $month = CarbonImmutable::today()->startOfMonth()->subMonths($i)->format('Y-m');
            $response = Http::withToken(config('hr.adms_ot_token'))->timeout(120)
                ->get(rtrim(config('hr.adms_url'), '/').'/api/hr/worker-ot', ['month' => $month]);
            if (! $response->ok() || ! is_array($response->json('sites'))) {
                // ดึงไม่ได้ = เก็บยอดเดิมของเดือนนั้นไว้
                $this->error("{$month}: ดึงไม่สำเร็จ (HTTP {$response->status()})");
                $failed++;

                continue;
            }
            $rows = collect($response->json('sites'))->map(fn (array $s) => [
                'month' => $month, 'site' => (string) $s['site'], 'workers' => (int) $s['workers'],
                'ot_workers' => (int) $s['ot_workers'], 'ot_hours' => (float) $s['ot_hours'],
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::transaction(function () use ($month, $rows) {
                DB::table('adms_site_ot')->where('month', $month)->delete();
                DB::table('adms_site_ot')->insert($rows->all());
            });
            $this->info("{$month}: {$rows->count()} ไซต์ · OT ".number_format($rows->sum('ot_hours'), 1).' ชม.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
