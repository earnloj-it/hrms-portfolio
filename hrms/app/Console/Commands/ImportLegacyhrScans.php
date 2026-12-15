<?php

namespace App\Console\Commands;

use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader;

/**
 * นำเข้าประวัติการสแกนย้อนหลังจาก LegacyHR › รายงาน › รายงานการลงเวลา (ไฟล์ Excel ที่กดปุ่ม EXCEL)
 * คอลัมน์ที่ใช้ (หาจากหัวตาราง): รหัสพนักงาน, รหัสลายนิ้วมือ, วิธีการ, ลงเวลา (วัน-เวลา), ชื่ออุปกรณ์, ชื่อสถานที่ (lat,long)
 * แถวหัวกลุ่ม "สำนักงานสาขา: …" / "แผนก: …" ที่แทรกอยู่ในไฟล์ถูกข้ามเอง (ไม่มีรหัส/เวลา)
 *
 * เขียนลง attendance_punches (source = legacyhr, device_sn = "HS-<ชื่อเครื่อง>") — รันซ้ำได้ ไม่ซ้ำแถว (unique device_sn+pin+punched_at)
 * หลังนำเข้าให้รัน hr:process-attendance --from --to เพื่อสร้างสรุปรายวัน (ต้องมีกะ + วันหยุดของช่วงนั้นก่อน)
 */
class ImportLegacyhrScans extends Command
{
    protected $signature = 'hr:import-hs-scans {file : ไฟล์ .xlsx จากรายงานการลงเวลา} {--dry-run : นับและสรุปโดยไม่บันทึก}';

    protected $description = 'นำเข้าประวัติการสแกนนิ้ว/ลงเวลาย้อนหลังจาก LegacyHR';

    /** ชื่อหัวคอลัมน์ที่ยอมรับ (ไฟล์ Excel กับตารางบนหน้าจอใช้คำต่างกัน) */
    private const HEADERS = [
        'code' => ['รหัสพนักงาน'],
        'pin' => ['รหัสลายนิ้วมือ'],
        'method' => ['วิธีการ'],
        'time' => ['ลงเวลา', 'เวลา'],
        'device' => ['ชื่ออุปกรณ์', 'ชื่อเครื่อง'],
        'place' => ['ชื่อสถานที่', 'สถานที่'],
    ];

    public function handle(): int
    {
        $reader = new Reader;
        try {
            $reader->open($this->argument('file'));
        } catch (\Throwable $e) {
            $this->error('เปิดไฟล์ไม่ได้: '.$e->getMessage());

            return self::FAILURE;
        }

        $pins = Employee::withTrashed()->whereNotNull('scan_pin')->pluck('employee_code', 'scan_pin')->all();
        $stats = ['rows' => 0, 'bad' => 0, 'inserted' => 0, 'months' => [], 'methods' => [], 'devices' => [], 'unknown' => [], 'known' => [], 'min' => null, 'max' => null];
        $map = null;
        $batch = [];
        $now = now();

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $cells = array_map(fn ($value) => $value instanceof \DateTimeInterface ? $value : trim((string) $value), $row->toArray());

                if ($map === null) {
                    // หัวตารางอาจไม่ได้อยู่บรรทัดแรก (มีชื่อรายงาน/ช่วงวันที่นำหน้า)
                    $found = [];
                    $heads = array_map(fn ($c) => is_string($c) ? preg_replace('/\s+/u', '', $c) : '', $cells);
                    foreach (self::HEADERS as $key => $labels) {
                        foreach ($labels as $label) {
                            if (($index = array_search($label, $heads, true)) !== false) {
                                $found[$key] = $index;
                                break;
                            }
                        }
                    }
                    if (isset($found['pin'], $found['time'])) {
                        $map = $found;
                    }

                    continue;
                }

                $pin = (string) ($cells[$map['pin']] ?? '') ?: (string) ($cells[$map['code'] ?? -1] ?? '');
                $at = $this->parseTime($cells[$map['time']] ?? null);
                if ($pin === '' || ! $at) {
                    $stats['bad'] += ($pin === '' && ! $at) ? 0 : 1;   // แถวว่าง/แถวสรุปท้ายตารางไม่นับเป็นข้อผิดพลาด

                    continue;
                }

                $stats['rows']++;
                $device = (string) ($cells[$map['device'] ?? -1] ?? '');
                $method = (string) ($cells[$map['method'] ?? -1] ?? '');
                $month = $at->format('Y-m');
                $stats['months'][$month] = ($stats['months'][$month] ?? 0) + 1;
                $stats['methods'][$method] = ($stats['methods'][$method] ?? 0) + 1;
                $stats['devices'][$device] = ($stats['devices'][$device] ?? 0) + 1;
                $stats[isset($pins[$pin]) ? 'known' : 'unknown'][$pin] = true;
                $stats['min'] = $stats['min'] && $stats['min']->lt($at) ? $stats['min'] : $at;
                $stats['max'] = $stats['max'] && $stats['max']->gt($at) ? $stats['max'] : $at;

                [$latitude, $longitude] = $this->parsePlace((string) ($cells[$map['place'] ?? -1] ?? ''));
                $batch[] = [
                    'source' => 'legacyhr',
                    'device_sn' => mb_substr('HS-'.($device !== '' ? $device : 'unknown'), 0, 50),
                    'pin' => mb_substr($pin, 0, 24),
                    'punched_at' => $at->format('Y-m-d H:i:s'),
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                if (count($batch) >= 500) {
                    $stats['inserted'] += $this->flush($batch);
                    $batch = [];
                }
            }
            break; // ใช้เฉพาะชีตแรก
        }
        $stats['inserted'] += $this->flush($batch);
        $reader->close();

        if ($map === null) {
            $this->error('ไม่พบหัวตาราง (ต้องมีคอลัมน์ "รหัสลายนิ้วมือ" และ "เวลา")');

            return self::FAILURE;
        }

        ksort($stats['months']);
        arsort($stats['devices']);
        $prefix = $this->option('dry-run') ? '[dry-run] ' : '';
        $this->info("{$prefix}อ่าน {$stats['rows']} รายการ ช่วง ".$stats['min']?->format('d/m/Y').' – '.$stats['max']?->format('d/m/Y')
            .($this->option('dry-run') ? '' : " · บันทึกใหม่ {$stats['inserted']} (ที่เหลือมีอยู่แล้ว)"));
        $this->line('รายเดือน: '.collect($stats['months'])->map(fn ($n, $m) => "{$m}={$n}")->implode(', '));
        $this->line('วิธีการ: '.collect($stats['methods'])->map(fn ($n, $m) => ($m ?: '-')."={$n}")->implode(', '));
        $this->line('เครื่อง: '.collect($stats['devices'])->map(fn ($n, $d) => ($d ?: '-')."={$n}")->implode(', '));
        $this->line('พนักงานที่มีการสแกน: '.count($stats['known']).' คน'.($stats['bad'] ? " · แถวอ่านไม่ได้ {$stats['bad']}" : ''));
        if ($stats['unknown']) {
            $this->warn('รหัสลายนิ้วมือที่ไม่ตรงกับพนักงานในระบบ ('.count($stats['unknown']).'): '.implode(', ', array_slice(array_keys($stats['unknown']), 0, 40)));
        }

        return self::SUCCESS;
    }

    private function flush(array $batch): int
    {
        return $batch && ! $this->option('dry-run') ? DB::table('attendance_punches')->insertOrIgnore($batch) : 0;
    }

    /** "02/01/2026 08:36:00" (วัน/เดือน/ปี ค.ศ. หรือ พ.ศ.) หรือเซลล์ชนิดวันที่ของ Excel */
    private function parseTime(mixed $value): ?CarbonImmutable
    {
        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($value);
        }
        if (! preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})\s+(\d{1,2}):(\d{2})(?::(\d{2}))?#', (string) $value, $m)) {
            return null;
        }
        $year = (int) $m[3] - ((int) $m[3] > 2400 ? 543 : 0);

        return checkdate((int) $m[2], (int) $m[1], $year)
            ? CarbonImmutable::create($year, (int) $m[2], (int) $m[1], (int) $m[4], (int) $m[5], (int) ($m[6] ?? 0))
            : null;
    }

    /** @return array{0: ?float, 1: ?float} */
    private function parsePlace(string $value): array
    {
        return preg_match('/^\s*(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)\s*$/', $value, $m) ? [(float) $m[1], (float) $m[2]] : [null, null];
    }
}
