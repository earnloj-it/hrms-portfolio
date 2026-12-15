<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\PayPeriod;
use App\Models\SiteOffQuota;
use Illuminate\Console\Command;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * แผนโควตาวันหยุดพนักงานไซต์งานจากไฟล์ของ HR "รายการวันหยุดพนง.หน้างานประจำปี 2569 - 2570.xlsx" แผ่น "ปี2570"
 *   หัวตาราง (ลำดับ, ชื่อ - สกุล, …, มกราคม … ธันวาคม), ช่องเดือน = วันหยุดที่เลือกเองได้ (1 หรือ 2)
 * โควตาของเดือน = ค่าในช่อง + วันหยุดหลังจ่ายค่าแรง 2 วัน (ประกาศไซต์งาน: เดือนละ 2 วันทุกเดือน) → 3 หรือ 4 วัน รวม 42 วัน/ปี
 * จับคู่พนักงานด้วยชื่อ-สกุล (ตัดคำนำหน้า) แล้วตั้งปฏิทินวันหยุดเป็น "ไซต์งาน" — รันซ้ำได้ ใช้ --dry-run ดูก่อน
 */
class ImportSiteOffQuota extends Command
{
    private const PAYDAY_OFFS_PER_MONTH = 2;

    private const YEAR_TOTAL = 42; // SITE_OFF_YEAR

    protected $signature = 'hr:import-site-quota {file} {year=2570 : ปี พ.ศ. = ชื่อแผ่น "ปี2570"} {--dry-run}';

    protected $description = 'นำเข้าแผนโควตาวันหยุดรายเดือนของพนักงานไซต์งานจากไฟล์ Excel ของ HR';

    public function handle(): int
    {
        $year = (int) $this->argument('year');
        $sheet = IOFactory::load($this->argument('file'))->getSheetByName("ปี{$year}");
        if (! $sheet) {
            $this->error("ไม่พบแผ่น ปี{$year}");

            return self::FAILURE;
        }
        $rows = $sheet->toArray(null, true, false);
        $header = collect($rows)->search(fn (array $row) => in_array('มกราคม', $row, true));
        // คอลัมน์เดือนของปีนี้: หัวตรงชื่อเดือนเต็ม ("ธันวาคม 69" ของปีก่อนไม่ตรง)
        $months = array_filter(array_map(fn ($head) => array_search(trim((string) $head), PayPeriod::THAI_MONTHS, true) ?: null, $rows[$header] ?? []));
        if (count($months) !== 12) {
            $this->error('ไม่พบหัวตารางครบ 12 เดือน (มกราคม … ธันวาคม)');

            return self::FAILURE;
        }

        $normalize = fn (string $name) => mb_strtolower(preg_replace(['/^(นางสาว|นาง|นาย|น\.ส\.?)\s*/u', '/\s+/u'], ['', ' '], trim($name)));
        $active = Employee::where('status', '!=', 'resigned')->get();
        $employees = $active->keyBy(fn (Employee $e) => $normalize("{$e->first_name} {$e->last_name}"));
        // นามสกุลในไฟล์ HR สะกดต่างจากระบบบางคน → ใช้ชื่อต้นเมื่อไม่ซ้ำกับใคร (แสดง "จับคู่ด้วยชื่อต้น" ให้ตรวจ)
        $byFirst = $active->groupBy(fn (Employee $e) => $normalize($e->first_name))->filter(fn ($group) => $group->count() === 1)->map->first();
        $dry = (bool) $this->option('dry-run');
        $missing = [];
        $people = 0;

        foreach (array_slice($rows, $header + 1) as $row) {
            if (! is_numeric($row[0] ?? null) || blank($row[1] ?? null)) {
                continue;
            }
            $name = $normalize((string) $row[1]);
            $employee = $employees->get($name) ?? $byFirst->get(explode(' ', $name)[0]);
            if (! $employee) {
                $missing[] = trim((string) $row[1]);

                continue;
            }
            $quota = [];
            foreach ($months as $col => $month) {
                if (is_numeric($row[$col] ?? null)) {
                    $quota[$month] = (int) $row[$col] + self::PAYDAY_OFFS_PER_MONTH;
                }
            }
            $total = array_sum($quota);
            $this->line("{$employee->employee_code} {$employee->full_name}: ".implode(' ', $quota)." = {$total} วัน"
                .($employees->has($name) ? '' : ' (จับคู่ด้วยชื่อต้น — ในไฟล์: '.trim((string) $row[1]).')')
                .(count($quota) === 12 && $total !== self::YEAR_TOTAL ? ' ⚠ ไม่ใช่ '.self::YEAR_TOTAL : ''));
            $people++;
            if ($dry) {
                continue;
            }
            $employee->update(['holiday_calendar' => 'site']);
            foreach ($quota as $month => $days) {
                SiteOffQuota::updateOrCreate(
                    ['employee_id' => $employee->id, 'month' => sprintf('%d-%02d-01', $year - 543, $month)],
                    ['days' => $days],
                );
            }
        }

        if ($missing) {
            $this->warn('ไม่พบในระบบ (ไม่ได้นำเข้า): '.implode(', ', $missing));
        }
        $this->info(($dry ? '[dry-run] จะนำเข้า ' : 'นำเข้าแล้ว ')."{$people} คน");

        return self::SUCCESS;
    }
}
