<?php

namespace App\Console\Commands;

use App\Models\AttendanceCycleSummary;
use App\Models\Employee;
use App\Support\HrRules;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use OpenSpout\Reader\XLSX\Reader;

/**
 * นำเข้ายอดสรุปเวลารายรอบจาก LegacyHR › รายงาน › รายงานผลการคำนวณเวลา (Excel "รายงานสรุปผลเวลาการทำงาน")
 * ไฟล์ไม่มีช่วงวันที่ในตัว → ต้องบอกรอบด้วย --month (และ --from/--to ถ้าช่วงที่ส่งออกไม่ตรงรอบตัดยอดปกติ)
 * ใช้คอลัมน์: วันทำงาน, มาทำงาน (วัน), สาย (ครั้ง, นาที), ขาดงาน (วัน) — เขียนลง attendance_cycle_summaries (รันซ้ำได้ ทับของรอบเดิม)
 */
class ImportLegacyhrTimeSummary extends Command
{
    protected $signature = 'hr:import-hs-timecalc {file : ไฟล์ .xlsx ของรอบนั้น} {--year= : ปี ค.ศ.} {--month= : เดือนของรอบ (1–12)} {--from= : วันแรกของช่วงที่ส่งออก (default ตามรอบตัดยอด)} {--to= : วันสุดท้ายของช่วง} {--dry-run}';

    protected $description = 'นำเข้ายอดสรุปเวลา (สาย/ขาด) รายรอบจาก LegacyHR';

    public function handle(HrRules $rules): int
    {
        $year = (int) $this->option('year');
        $month = (int) $this->option('month');
        if ($year < 2000 || $month < 1 || $month > 12) {
            $this->error('ต้องระบุ --year และ --month');

            return self::FAILURE;
        }
        [$from, $to] = $rules->cycle($year, $month);
        $from = $this->option('from') ? CarbonImmutable::parse($this->option('from')) : $from;
        $to = $this->option('to') ? CarbonImmutable::parse($this->option('to')) : $to;

        $reader = new Reader;
        try {
            $reader->open($this->argument('file'));
        } catch (\Throwable $e) {
            $this->error('เปิดไฟล์ไม่ได้: '.$e->getMessage());

            return self::FAILURE;
        }

        $col = null;
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $cells = $row->toArray();
                if ($col === null) {
                    // แถวหัวตาราง: ชื่อหัวอยู่ที่คอลัมน์แรกของแต่ละคู่ (วัน, ชั่วโมง/นาที)
                    $heads = array_map(fn ($c) => is_string($c) ? preg_replace('/\s+/u', '', $c) : '', $cells);
                    $find = fn (string $label) => array_search($label, $heads, true);
                    if ($find('สาย') !== false && $find('ขาดงาน') !== false) {
                        $col = ['work' => $find('วันทำงาน'), 'present' => $find('มาทำงาน'), 'late' => $find('สาย'), 'absent' => $find('ขาดงาน')];
                    }

                    continue;
                }
                $code = trim((string) ($cells[0] ?? ''));
                if (! preg_match('/^[0-9A-Za-z\-]{3,20}$/', $code) || ! is_numeric($cells[$col['work']] ?? null)) {
                    continue; // แถวหัวกลุ่ม สำนักงานสาขา / แผนก
                }
                $rows[$code] = [
                    'work_days' => (float) $cells[$col['work']],
                    'present_days' => (float) ($cells[$col['present']] ?: 0),
                    'late_count' => (int) ($cells[$col['late']] ?: 0),
                    'late_minutes' => (int) ($cells[$col['late'] + 1] ?: 0),
                    'absent_days' => (float) ($cells[$col['absent']] ?: 0),
                ];
            }
            break;
        }
        $reader->close();

        if ($col === null || count($rows) < 20) {
            $this->error('ไม่พบหัวตาราง (สาย / ขาดงาน) หรือมีพนักงานน้อยกว่า 20 คน — ยกเลิก');

            return self::FAILURE;
        }

        $employees = Employee::withTrashed()->whereIn('employee_code', array_map('strval', array_keys($rows)))->pluck('id', 'employee_code');
        $missing = array_diff(array_map('strval', array_keys($rows)), $employees->keys()->all());
        $grace = (int) $rules->get('late_grace_minutes');
        $late = collect($rows)->where('late_minutes', '>', 0);

        $this->info(($this->option('dry-run') ? '[dry-run] ' : '')."รอบ {$month}/".($year + 543).' ('.$from->format('d/m').'–'.$to->format('d/m/Y').'): '
            .count($rows).' คน · สาย '.$late->count().' คน รวม '.$late->sum('late_minutes').' นาที · เกินอนุโลม '
            .$late->where('late_minutes', '>', $grace)->count().' คน รวม '.$late->sum(fn ($r) => max(0, $r['late_minutes'] - $grace)).' นาที · ขาดงาน '
            .round(collect($rows)->sum('absent_days'), 3).' วัน');
        if ($missing) {
            $this->warn('  ไม่พบพนักงานในระบบ: '.implode(', ', $missing));
        }
        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        foreach ($rows as $code => $values) {
            if (isset($employees[(string) $code])) {
                AttendanceCycleSummary::updateOrCreate(
                    ['employee_id' => $employees[(string) $code], 'year' => $year, 'month' => $month],
                    $values + ['from_date' => $from, 'to_date' => $to, 'source' => 'legacyhr'],
                );
            }
        }

        return self::SUCCESS;
    }
}
