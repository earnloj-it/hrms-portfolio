<?php

namespace App\Legacyhr;

use App\Models\AttendancePunch;
use App\Models\WorkScheduleDay;
use App\Support\HrRules;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * ปลายทางเดียวของเส้นดึงข้อมูล LegacyHR (เครื่อง IT: HRscan/src/acmehrms) — ดู docs/legacyhr-bridge.md
 *   GET  /api/legacyhr/status   เปิดอยู่ไหม / มีข้อมูลถึงวันไหนแล้ว
 *   POST /api/legacyhr/sync     { part, from?, to?, data }
 * ยืนยันด้วย Bearer HRSCAN_TOKEN; สวิตช์ปิดอยู่ที่หน้ากฎบริษัท (legacyhr_sync) — ปิดแล้วไม่รับข้อมูลใด ๆ
 */
class BridgeController
{
    public function status(Request $request): JsonResponse
    {
        $this->authorizeToken($request);

        // รอบตัดยอดของเมื่อวาน (วันนี้ยังไม่จบวัน): วันแรกของรอบ ถึงเมื่อวาน
        $yesterday = CarbonImmutable::yesterday();
        [$cycleFrom] = app(HrRules::class)->cycle(...app(HrRules::class)->cycleOf($yesterday));

        return response()->json([
            'enabled' => self::enabled(),
            // วันล่าสุดที่มีสแกนจาก LegacyHR (วันนั้นอาจยังไม่ครบวัน — ฝั่งดึงจะดึงวันนี้ซ้ำเสมอ)
            'last_scan' => ($last = AttendancePunch::where('source', 'legacyhr')->max('punched_at')) ? substr((string) $last, 0, 10) : null,
            'cycle' => ['from' => $cycleFrom->toDateString(), 'to' => $yesterday->toDateString()],
            'schedule_months' => WorkScheduleDay::where('source', 'legacyhr')->pluck('date')->map(fn ($date) => $date->format('Y-m'))->unique()->sort()->values(),
        ]);
    }

    public function sync(Request $request): JsonResponse
    {
        $this->authorizeToken($request);
        if (! self::enabled()) {
            return response()->json(['enabled' => false, 'message' => 'ปิดการดึงข้อมูลจาก LegacyHR แล้ว'], 423);
        }

        $input = $request->validate([
            'part' => ['required', Rule::in(array_keys(SyncRun::PARTS))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'dry_run' => ['boolean'],
            'data' => ['present', 'array', 'max:20000'],
        ]);
        $dry = (bool) ($input['dry_run'] ?? false);
        $run = new SyncRun(['part' => $input['part'], 'from_date' => $input['from'] ?? null, 'to_date' => $input['to'] ?? null]);

        try {
            $result = app(Importer::class)->run($input['part'], $input['data'], $input['from'] ?? null, $input['to'] ?? null, $dry);
            $run->fill(['ok' => true, 'counts' => $result['counts'], 'message' => implode("\n", $result['notes'])]);
        } catch (\Throwable $e) {
            report($e);
            // ข้อความของ guard (RuntimeException) แสดงได้; ข้อผิดพลาดอื่นไม่เผยรายละเอียดภายใน
            $run->fill(['ok' => false, 'message' => $e instanceof GuardException ? $e->getMessage() : class_basename($e)]);
        }
        $dry || $run->save();

        return response()->json(['ok' => $run->ok, 'counts' => $run->counts, 'message' => $run->message], $run->ok ? 200 : 422);
    }

    public static function enabled(): bool
    {
        return (bool) HrRules::value('legacyhr_sync');
    }

    private function authorizeToken(Request $request): void
    {
        $token = (string) config('hr.hrscan_token');
        abort_if($token === '', 503, 'HRSCAN_TOKEN is not configured');
        abort_unless(hash_equals($token, (string) $request->bearerToken()), 401);
    }
}
