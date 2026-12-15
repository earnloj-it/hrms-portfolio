<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Services\AccountIssuer;
use Illuminate\Console\Command;

class IssueAccounts extends Command
{
    protected $signature = 'hr:issue-accounts {--employee= : ออกเฉพาะรหัสพนักงานนี้}';

    protected $description = 'ออกบัญชีให้พนักงานที่ยังไม่มีบัญชี (ยกเว้นพ้นสภาพ) — รหัสผ่านชั่วคราวเขียนลงไฟล์ CSV ไม่แสดงบนจอ';

    public function handle(AccountIssuer $issuer): int
    {
        if (! config('hr.employee_web_accounts')) {
            $this->error('ปิดการออกบัญชีเว็บให้พนักงานแล้ว (พนักงานใช้ผ่าน LINE LIFF) — เปิดด้วย HR_EMPLOYEE_WEB_ACCOUNTS=true ถ้าต้องการจริง');

            return self::FAILURE;
        }

        $employees = Employee::with(['department', 'site'])
            ->where('status', '!=', 'resigned')
            ->whereDoesntHave('user')
            ->when($this->option('employee'), fn ($q, $code) => $q->where('employee_code', $code))
            ->orderBy('department_id')->orderBy('employee_code')
            ->get();

        if ($employees->isEmpty()) {
            $this->info('ไม่มีพนักงานที่ต้องออกบัญชี');

            return self::SUCCESS;
        }

        // ไฟล์ใบแจกรหัส: private disk, chmod 600 — HR ดาวน์โหลดไปพิมพ์แจกแล้วลบทิ้ง
        $path = storage_path('app/private/initial-passwords-'.now()->format('Ymd-His').'.csv');
        @mkdir(dirname($path), 0700, true);
        $file = fopen($path, 'w');
        @chmod($path, 0600);
        fwrite($file, "\xEF\xBB\xBF"); // BOM ให้ Excel เปิดภาษาไทยถูก
        fputcsv($file, ['รหัสพนักงาน (ใช้เข้าระบบ)', 'ชื่อ-สกุล', 'หน่วยงาน', 'ไซต์งาน', 'รหัสผ่านชั่วคราว']);

        $count = 0;
        foreach ($employees as $employee) {
            if ($result = $issuer->issue($employee)) {
                fputcsv($file, [$employee->employee_code, $employee->full_name, $employee->department?->name, $employee->site?->name, $result['password']]);
                $count++;
            }
        }
        fclose($file);

        $this->info("ออกบัญชี {$count} คน — ใบแจกรหัสผ่าน: {$path}");
        $this->warn('ระบบบังคับเปลี่ยนรหัสผ่านเมื่อเข้าครั้งแรก · แจกแล้วลบไฟล์นี้ทิ้ง');

        return self::SUCCESS;
    }
}
