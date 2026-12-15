<?php

namespace App\Console\Commands;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Site;
use App\Support\HrRules;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * นำเข้าพนักงานตั้งต้นจากตาราง hms_employees ของ adms (export เป็น JSON)
 *   บน server adms:  php artisan tinker --execute="echo App\Models\HmsEmployee::all()->toJson();" > hms.json
 * รันซ้ำได้: จับคู่ด้วย employee_code — อัปเดตเฉพาะ ชื่อ/ชื่อเล่น/แผนก/ประเภท/สถานะ ไม่ทับข้อมูลที่ HR กรอกเพิ่มในระบบนี้
 */
class ImportHmsEmployees extends Command
{
    protected $signature = 'hr:import-hms {file : ไฟล์ JSON จาก hms_employees หรือรายงานทะเบียนพนักงาน LegacyHR} {--dry-run} {--overwrite : ทับตำแหน่ง/วันที่/เพศ ที่ต่างจาก LegacyHR}';

    protected $description = 'นำเข้า/อัปเดตพนักงานจาก LegacyHR (ผ่าน hms_employees ของ adms)';

    private const PREFIXES = ['นางสาว', 'น.ส.', 'นาย', 'นาง', 'Mr.', 'Mrs.', 'Ms.', 'Miss'];

    public function handle(): int
    {
        $rows = json_decode((string) @file_get_contents($this->argument('file')), true);
        if (! is_array($rows) || count($rows) < 20) {
            // guard เดียวกับ HRscan: payload เล็กผิดปกติ = scrape เพี้ยน ไม่นำเข้า
            $this->error('ไฟล์อ่านไม่ได้ หรือมีน้อยกว่า 20 คน — ยกเลิก');

            return self::FAILURE;
        }

        $created = $updated = 0;
        foreach ($rows as $row) {
            $code = trim((string) ($row['hms_emp_id'] ?? ''));
            if ($code === '') {
                continue;
            }

            [$prefix, $first, $last] = self::splitName((string) ($row['full_name'] ?? ''));
            $active = (bool) ($row['active'] ?? true);

            $department = $this->department($row['dept'] ?? null);

            $attributes = [
                'prefix' => $prefix,
                'first_name' => $first,
                'last_name' => $last,
                'nickname' => $row['nickname'] ?? null,
                'department_id' => $department?->id,
                // ประเภทพนักงานว่างในทะเบียน = ไม่แตะค่าเดิม (ไม่เดาเป็นรายเดือน)
            ] + (filled($row['emp_type'] ?? null) ? ['employment_type' => self::employmentType($row['emp_type'])] : []);

            // ข้อมูลเสริมจากรายงานทะเบียนพนักงานของ LegacyHR (ไม่มีในตาราง hms_employees ของ adms) — ส่งมาเฉพาะคีย์ที่มี
            $extra = array_filter([
                'position_id' => $this->position($row['position'] ?? null)?->id,
                'start_date' => self::date($row['start_date'] ?? null),
                'probation_end_date' => self::date($row['probation_end_date'] ?? null),
                'end_date' => self::date($row['end_date'] ?? null),
                'gender' => self::gender($row['gender'] ?? null),
                'birth_date' => self::date($row['birth_date'] ?? null),
                'phone' => trim((string) ($row['phone'] ?? '')) ?: null,
                'national_id' => preg_replace('/\D/', '', (string) ($row['national_id'] ?? '')) ?: null,
            ], fn ($value) => $value !== null);

            $employee = Employee::withTrashed()->where('employee_code', $code)->first();
            if ($employee) {
                // เติมเฉพาะช่องที่ยังว่าง; ช่องที่มีค่าอยู่แล้วและไม่ตรงกับ LegacyHR ให้รายงาน (ทับเมื่อสั่ง --overwrite)
                foreach ($extra as $key => $value) {
                    $current = $employee->{$key} instanceof \DateTimeInterface ? $employee->{$key}->format('Y-m-d') : $employee->{$key};
                    if (blank($current) || ($current != $value && $this->option('overwrite'))) {
                        $attributes[$key] = $value;
                    } elseif ($current != $value) {
                        // ข้อมูลส่วนบุคคลไม่พิมพ์ค่าออกหน้าจอ/log
                        $this->warn("  {$code}: {$key} ".(in_array($key, ['birth_date', 'phone', 'national_id'], true) ? 'ไม่ตรงกับในระบบ' : "ในระบบ = {$current} · LegacyHR = {$value}").' (ไม่ทับ)');
                    }
                }
            }

            if ($this->option('dry-run')) {
                if ($employee) {
                    $changed = collect($attributes)->filter(fn ($value, $key) => $employee->{$key} != $value && ! $employee->{$key} instanceof \DateTimeInterface);
                    if ($changed->isNotEmpty() || (! $active && $employee->status !== 'resigned')) {
                        $this->line("  {$code} {$employee->full_name}: ".$changed->keys()->implode(', ').(! $active && $employee->status !== 'resigned' ? ' → พ้นสภาพ' : ''));
                    }
                    $updated++;
                } else {
                    $this->line("  + {$code} ".($row['full_name'] ?? '').' ('.($row['dept'] ?? '-').')');
                    $created++;
                }

                continue;
            }

            if ($employee) {
                // ไซต์งาน: เติมให้คนที่ยังว่าง และย้ายตามหน่วยงานใหม่เมื่อไซต์เดิมยังเป็นไซต์ของหน่วยงานเดิม
                // (ถ้า HR ตั้งไซต์ต่างจากหน่วยงานไว้เอง จะไม่ทับ)
                $followsDepartment = $employee->department_id !== $department?->id
                    && $employee->site_id === $employee->department?->site_id;
                if ($department?->site_id && (! $employee->site_id || $followsDepartment)) {
                    $attributes['site_id'] = $department->site_id;
                }
                // สถานะ: เปลี่ยนเป็นพ้นสภาพเมื่อ LegacyHR บอกว่าออกแล้วเท่านั้น (ไม่ดึงคนที่ HR ตั้ง probation กลับเป็น active)
                $employee->update($attributes + ($active ? [] : ['status' => 'resigned']));
                $updated++;
            } else {
                Employee::create($attributes + $extra + [
                    'site_id' => $department?->site_id,
                    'employee_code' => $code,
                    'scan_pin' => ctype_digit($code) && ! Employee::where('scan_pin', $code)->exists() ? $code : null,
                    'status' => self::initialStatus($active, $extra),
                ]);
                $created++;
            }
        }

        $this->info(($this->option('dry-run') ? '[dry-run] ' : '')."เพิ่มใหม่ {$created} คน, อัปเดต {$updated} คน");

        return self::SUCCESS;
    }

    /** "นายสมชาย ใจดี" → ['นาย', 'สมชาย', 'ใจดี'] */
    public static function splitName(string $fullName): array
    {
        $name = trim(preg_replace('/\s+/u', ' ', $fullName));
        $prefix = null;
        foreach (self::PREFIXES as $candidate) {
            if (str_starts_with($name, $candidate)) {
                $prefix = $candidate;
                $name = trim(mb_substr($name, mb_strlen($candidate)));
                break;
            }
        }
        [$first, $last] = array_pad(explode(' ', $name, 2), 2, null);

        return [$prefix, $first ?: $fullName, $last];
    }

    /** ตำแหน่งตามชื่อใน LegacyHR — dry-run ไม่สร้างใหม่ */
    private function position(?string $name): ?Position
    {
        $name = trim((string) $name);
        if ($name === '' || $name === '-') {
            return null;
        }

        return $this->option('dry-run') ? Position::where('name', $name)->first() : Position::firstOrCreate(['name' => $name]);
    }

    /** รับ Y-m-d หรือ d/m/Y (ปี พ.ศ. แปลงเป็น ค.ศ.) → Y-m-d */
    public static function date(?string $value): ?string
    {
        $value = trim((string) $value);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $m)) {
            [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $value, $m)) {
            [$day, $month, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }
        $year -= $year > 2400 ? 543 : 0;

        return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }

    private static function gender(?string $value): ?string
    {
        return match (true) {
            in_array($value, ['male', 'ชาย', 'M'], true) => 'male',
            in_array($value, ['female', 'หญิง', 'F'], true) => 'female',
            default => null,
        };
    }

    /** สถานะของพนักงานที่เพิ่งนำเข้า: ยังไม่ถึงวันบรรจุ (หรือยังไม่ครบระยะทดลองงานนับจากวันเริ่มงาน) = ทดลองงาน */
    private static function initialStatus(bool $active, array $extra): string
    {
        if (! $active) {
            return 'resigned';
        }
        $probationEnd = $extra['probation_end_date']
            ?? (isset($extra['start_date']) ? CarbonImmutable::parse($extra['start_date'])->addDays((int) HrRules::value('probation_days'))->toDateString() : null);

        return $probationEnd && $probationEnd > CarbonImmutable::today()->toDateString() ? 'probation' : 'active';
    }

    public static function employmentType(string $hmsType): string
    {
        return match (true) {
            str_contains($hmsType, 'พาร์ต') => 'parttime',
            str_contains($hmsType, 'เหมา') => 'lumpsum',
            str_contains($hmsType, 'รายวัน') => 'daily',
            default => 'monthly',
        };
    }

    /**
     * "D012: ฝ่ายก่อสร้างโครงการ Alpha" → หน่วยงานรหัส D012 (โครงสร้างเดียวกับ LegacyHR)
     * ชื่อมีคำว่า "โครงการ" = ฝ่ายก่อสร้างโครงการ → สร้างไซต์งานคู่กัน; นอกนั้น = ฝ่ายสำนักงาน ผูกไซต์ "สำนักงานใหญ่"
     * (เดาประเภทเฉพาะตอนสร้างครั้งแรก — HR แก้ประเภท/ไซต์ได้ในหน้าหน่วยงาน แล้วจะไม่ถูกทับ)
     */
    private function department(?string $dept): ?Department
    {
        if (! $dept || ! preg_match('/^\s*([A-Za-z0-9\-]+)\s*:\s*(.+)$/u', $dept, $m)) {
            return null;
        }
        [$code, $name] = [$m[1], trim($m[2])];

        if ($existing = Department::where('code', $code)->first()) {
            return $existing;
        }
        if ($this->option('dry-run')) {
            return null;
        }

        $isProject = str_contains($name, 'โครงการ');
        $site = $isProject
            ? Site::firstOrCreate(['code' => $code], ['name' => trim(preg_replace('/^ฝ่ายก่อสร้าง\s*โครงการ\s*/u', '', $name)), 'type' => 'site'])
            : Site::firstOrCreate(['code' => 'HO'], ['name' => 'สำนักงานใหญ่', 'type' => 'office']);

        return Department::create(['code' => $code, 'name' => $name, 'type' => $isProject ? 'project' : 'office', 'site_id' => $site->id]);
    }
}
