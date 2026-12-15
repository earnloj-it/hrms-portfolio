<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\LeaveOpeningBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader;

/**
 * นำเข้าประวัติการลาย้อนหลังจาก LegacyHR › รายงาน › รายงานรายละเอียดโควตาการลา (Excel — ส่งออกได้ครั้งละ 20 คน จึงรับหลายไฟล์)
 * รูปแบบไฟล์: แถวหัวกลุ่ม "รหัส: ชื่อ (ชื่อเล่น) แผนก: …" ตามด้วยแถวรายวัน ลำดับ | วันที่ | ปี | ประเภทการลา | ช่องทาง | ชั่วโมงการลา (หน่วยเป็นวัน) | หมายเหตุ
 *
 *  - สร้างใบลาสถานะ "อนุมัติ" source = legacyhr: วันลาเต็มวันที่ติดกัน (ประเภท+หมายเหตุเดียวกัน) รวมเป็นใบเดียว, ลาไม่เต็มวันแยกใบ
 *    (0.5 วัน = ครึ่งวัน, เศษอื่น = รายชั่วโมง)
 *  - แถว "ขาดงาน" ไม่ใช่การลา → ไม่นำเข้า (นับให้ดูในสรุป)
 *  - นำเข้าซ้ำได้: ลบใบลา source = legacyhr ของปีนั้นของพนักงานในไฟล์ก่อน แล้วสร้างใหม่
 *  - ยอด "ใช้ไป" ที่ยกมาใน leave_opening_balances ของพนักงานในไฟล์ถูกตั้งเป็น 0 (สิทธิ์ที่ยกมายังอยู่) เพื่อไม่นับซ้ำกับประวัติรายใบ
 */
class ImportLegacyhrLeaves extends Command
{
    protected $signature = 'hr:import-hs-leaves {files* : ไฟล์ .xlsx จากรายงานรายละเอียดโควตาการลา} {--year= : ปี ค.ศ. (default ปีนี้)} {--dry-run}';

    protected $description = 'นำเข้าประวัติการลาย้อนหลังจาก LegacyHR';

    /** ชื่อประเภทใน LegacyHR (ขึ้นต้นด้วย) → รหัสประเภทลา — เรียงจากชื่อยาวไปสั้น */
    private const TYPE_PREFIXES = [
        'ลากิจฉุกเฉินไม่ได้รับค่าจ้าง' => '12',
        'ลาป่วยไม่มีใบรับรองแพทย์' => '11',
        'ลาป่วยไม่ได้รับค่าจ้าง' => '07',
        'ลาป่วยมีใบรับรองแพทย์' => '03',
        'ลากิจไม่ได้รับค่าจ้าง' => '02',
        'ลากิจได้รับค่าจ้าง' => '01',
        'ลากิจฉุกเฉิน' => '10',
        'ลาพักร้อน' => '06',
    ];

    public function handle(): int
    {
        $year = (int) ($this->option('year') ?: now()->year);
        $types = LeaveType::pluck('id', 'code');
        $typeNames = LeaveType::pluck('name', 'code');

        // รหัสพนักงาน → [วันที่ Y-m-d, รหัสประเภท, จำนวนวัน, หมายเหตุ]
        $rows = [];
        $absences = 0.0;
        $unknownTypes = [];
        foreach ($this->argument('files') as $file) {
            $reader = new Reader;
            try {
                $reader->open($file);
            } catch (\Throwable $e) {
                $this->error("เปิดไฟล์ไม่ได้: {$file}");

                return self::FAILURE;
            }
            $code = null;
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $cells = $row->toArray();
                    $first = is_string($cells[0] ?? null) ? trim($cells[0]) : '';
                    if (preg_match('/^(\S+?):\s/u', $first, $m) && ! isset($cells[3][0])) {
                        $code = $m[1];
                        $rows[$code] ??= [];

                        continue;
                    }
                    $date = $this->parseDate($cells[1] ?? null);
                    if (! $code || ! $date || $date->year !== $year) {
                        continue;
                    }
                    $name = trim((string) ($cells[3] ?? ''));
                    $days = (float) ($cells[5] ?? 0);
                    if (str_starts_with($name, 'ขาดงาน')) {
                        $absences += $days;

                        continue;
                    }
                    $typeCode = null;
                    foreach (self::TYPE_PREFIXES as $prefix => $candidate) {
                        if (str_starts_with($name, $prefix)) {
                            $typeCode = $candidate;
                            break;
                        }
                    }
                    if (! $typeCode || ! isset($types[$typeCode])) {
                        $unknownTypes[$name] = ($unknownTypes[$name] ?? 0) + 1;

                        continue;
                    }
                    if ($days > 0) {
                        $rows[$code][] = [$date->toDateString(), $typeCode, $days, trim((string) ($cells[6] ?? ''))];
                    }
                }
                break;
            }
            $reader->close();
        }

        $employees = Employee::withTrashed()->whereIn('employee_code', array_map('strval', array_keys($rows)))->get()->keyBy('employee_code');
        $missing = array_diff(array_map('strval', array_keys($rows)), $employees->keys()->all());
        $requests = [];
        $byType = [];
        foreach ($rows as $code => $items) {
            if (! $employees->has((string) $code)) {
                continue;
            }
            foreach ($this->merge($items) as $request) {
                $requests[] = ['employee_id' => $employees[(string) $code]->id] + $request;
                $byType[$request['type']] = ($byType[$request['type']] ?? 0) + $request['days'];
            }
        }

        $employeeIds = $employees->pluck('id')->all();
        $openingUsed = (float) LeaveOpeningBalance::where('year', $year)->whereIn('employee_id', $employeeIds)->sum('used');

        ksort($byType);
        $prefix = $this->option('dry-run') ? '[dry-run] ' : '';
        $this->info("{$prefix}พนักงานในไฟล์ ".count($rows).' คน (พบในระบบ '.$employees->count().') · ใบลาที่จะสร้าง '.count($requests).' ใบ รวม '.round(array_sum($byType), 3).' วัน');
        foreach ($byType as $typeCode => $days) {
            $this->line("  {$typeCode} {$typeNames[$typeCode]}: ".round($days, 3).' วัน');
        }
        $this->line('  (ขาดงานใน LegacyHR '.round($absences, 3).' วัน — ไม่นำเข้า) · ยอด "ใช้ไป" ที่ยกมาเดิมของปี '.($year + 543).": {$openingUsed} วัน");
        if ($missing) {
            $this->warn('  ไม่พบพนักงานในระบบ: '.implode(', ', $missing));
        }
        if ($unknownTypes) {
            $this->warn('  ประเภทที่ไม่รู้จัก: '.collect($unknownTypes)->map(fn ($n, $name) => "{$name} ({$n})")->implode(', '));
        }
        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        DB::transaction(function () use ($requests, $employeeIds, $types, $year) {
            LeaveRequest::where('source', 'legacyhr')->whereIn('employee_id', $employeeIds)->whereYear('start_date', $year)->delete();
            LeaveOpeningBalance::where('year', $year)->whereIn('employee_id', $employeeIds)->update(['used' => 0]);

            foreach ($requests as $request) {
                $model = new LeaveRequest([
                    'employee_id' => $request['employee_id'], 'leave_type_id' => $types[$request['type']],
                    'start_date' => $request['start'], 'end_date' => $request['end'],
                    'day_part' => $request['part'], 'days' => $request['days'], 'reason' => $request['note'] ?: null,
                ]);
                $model->forceFill(['status' => 'approved', 'decided_at' => now(), 'decision_note' => 'นำเข้าจาก LegacyHR', 'source' => 'legacyhr']);
                $model->saveQuietly();
            }
        });
        $this->info('นำเข้าเรียบร้อย — รัน hr:process-attendance ของช่วงนั้นเพื่อให้ใบลาหักล้างวันขาดงาน');

        return self::SUCCESS;
    }

    /**
     * รวมวันลาเต็มวันที่ติดกัน (ประเภท + หมายเหตุเดียวกัน) เป็นใบเดียว
     *
     * @param  array<int, array{0: string, 1: string, 2: float, 3: string}>  $items
     * @return array<int, array{type: string, start: string, end: string, part: string, days: float, note: string}>
     */
    private function merge(array $items): array
    {
        usort($items, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $out = [];
        foreach ($items as [$date, $type, $days, $note]) {
            $full = abs($days - 1.0) < 0.0005;
            $last = $out ? count($out) - 1 : null;
            if ($full && $last !== null && $out[$last]['part'] === 'full' && $out[$last]['type'] === $type && $out[$last]['note'] === $note
                && CarbonImmutable::parse($out[$last]['end'])->addDay()->toDateString() === $date) {
                $out[$last]['end'] = $date;
                $out[$last]['days'] += 1.0;

                continue;
            }
            $out[] = [
                'type' => $type, 'start' => $date, 'end' => $date, 'note' => $note, 'days' => round($days, 3),
                'part' => $full ? 'full' : (abs($days - 0.5) < 0.0005 ? 'am' : 'hour'),
            ];
        }

        return $out;
    }

    private function parseDate(mixed $value): ?CarbonImmutable
    {
        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($value)->startOfDay();
        }
        if (! preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', trim((string) $value), $m)) {
            return null;
        }
        $year = (int) $m[3] - ((int) $m[3] > 2400 ? 543 : 0);

        return checkdate((int) $m[2], (int) $m[1], $year) ? CarbonImmutable::create($year, (int) $m[2], (int) $m[1]) : null;
    }
}
