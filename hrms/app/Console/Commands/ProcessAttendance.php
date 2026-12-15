<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Services\AttendanceProcessor;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class ProcessAttendance extends Command
{
    protected $signature = 'hr:process-attendance {--from= : YYYY-MM-DD (default เมื่อวาน)} {--to= : YYYY-MM-DD (default วันนี้)} {--employee= : รหัสพนักงาน}';

    protected $description = 'ประมวลผลการสแกน → สรุปเวลารายวัน (attendance_days)';

    public function handle(AttendanceProcessor $processor): int
    {
        $from = CarbonImmutable::parse($this->option('from') ?? 'yesterday');
        $to = CarbonImmutable::parse($this->option('to') ?? 'today');

        $employees = $this->option('employee')
            ? Employee::where('employee_code', $this->option('employee'))->get()
            : null;

        $count = $processor->processRange($from, $to, $employees);
        $this->info("ประมวลผล {$from->toDateString()} ถึง {$to->toDateString()} : {$count} รายการ");

        return self::SUCCESS;
    }
}
