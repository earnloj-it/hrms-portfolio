<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\LeaveOpeningBalance;
use App\Models\LeaveType;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * นำเข้ายอดยกมาการลา + วันเริ่มงาน/วันบรรจุ จากหน้า "โควตาการลา" ของ LegacyHR
 * รูปแบบไฟล์ (1 บรรทัด/คน, # = comment):
 *   รหัส|วันเริ่มงาน d/m/Y|วันบรรจุ d/m/Y หรือ -|ใช้/โควตา × 9 ประเภท (01,02,03,06,07,10,11,12,09-ขาดงาน)
 * รันซ้ำได้ (upsert) — ขาดงาน (09) ไม่นำเข้า เพราะไม่ใช่การลา
 */
class ImportLeaveBalances extends Command
{
    protected $signature = 'hr:import-leave-balances {file} {--year= : ปี ค.ศ. ของยอดยกมา (default ปีนี้)} {--dry-run}';

    protected $description = 'นำเข้ายอดยกมาการลา + วันเริ่มงาน จาก LegacyHR';

    private const TYPE_CODES = ['01', '02', '03', '06', '07', '10', '11', '12'];

    public function handle(): int
    {
        $lines = @file($this->argument('file'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (! $lines) {
            $this->error('อ่านไฟล์ไม่ได้');

            return self::FAILURE;
        }

        $year = (int) ($this->option('year') ?: now()->year);
        $types = LeaveType::whereIn('code', self::TYPE_CODES)->get()->keyBy('code');
        if ($types->count() !== count(self::TYPE_CODES)) {
            $this->error('ประเภทการลาในระบบไม่ครบ 8 รหัส — รัน db:seed ก่อน');

            return self::FAILURE;
        }

        $done = $balances = 0;
        $missing = [];

        foreach ($lines as $line) {
            if (str_starts_with(trim($line), '#')) {
                continue;
            }
            $cols = explode('|', trim($line));
            if (count($cols) < 3 + count(self::TYPE_CODES)) {
                $this->warn("ข้ามบรรทัดรูปแบบผิด: {$cols[0]}");

                continue;
            }

            $employee = Employee::withTrashed()->where('employee_code', $cols[0])->first();
            if (! $employee) {
                $missing[] = $cols[0];

                continue;
            }
            $done++;
            if ($this->option('dry-run')) {
                continue;
            }

            // วันเริ่มงาน/วันบรรจุ: เติมจาก LegacyHR (ต้นทางของอายุงาน) — วันบรรจุยังไม่ถึง = ยังทดลองงาน
            $start = self::date($cols[1]);
            $confirmed = self::date($cols[2]);
            $employee->fill(array_filter(['start_date' => $start, 'probation_end_date' => $confirmed]));
            if ($employee->status !== 'resigned') {
                $employee->status = $confirmed && $confirmed->isFuture() || ! $confirmed ? 'probation' : 'active';
            }
            $employee->save();

            foreach (self::TYPE_CODES as $i => $code) {
                [$used, $quota] = array_map('floatval', explode('/', $cols[3 + $i]) + [1 => 0]);
                $type = $types[$code];

                // ประเภทที่ใช้โควตาร่วม (10 → 01): สิทธิ์อยู่ที่ประเภทหลัก เก็บเฉพาะ used
                // ประเภทไม่รับค่าจ้างที่ไม่จำกัด (โควตา 0): ไม่ override สิทธิ์
                $entitlement = $type->shares_quota_with_id || (! $type->is_paid && $quota == 0.0) ? null : $quota;

                LeaveOpeningBalance::updateOrCreate(
                    ['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => $year],
                    ['entitlement' => $entitlement, 'used' => $used, 'source' => 'legacyhr']
                );
                $balances++;
            }
        }

        $this->info(($this->option('dry-run') ? '[dry-run] ' : '')."พนักงาน {$done} คน, ยอดยกมา {$balances} รายการ (ปี {$year})");
        if ($missing) {
            $this->warn('ไม่พบรหัสพนักงานในระบบ: '.implode(', ', $missing));
        }

        return self::SUCCESS;
    }

    private static function date(string $value): ?CarbonImmutable
    {
        return preg_match('#^\d{2}/\d{2}/\d{4}$#', trim($value)) ? CarbonImmutable::createFromFormat('!d/m/Y', trim($value)) : null;
    }
}
