<?php

namespace App\Console\Commands;

use App\Http\Controllers\MagicLoginController;
use App\Models\User;
use Illuminate\Console\Command;

class MagicLink extends Command
{
    protected $signature = 'hr:magic-link {login : อีเมลหรือรหัสพนักงาน}';

    protected $description = 'สร้างลิงก์เข้าระบบครั้งเดียว (30 นาที) สำหรับผู้ใช้ที่ลืมรหัสผ่าน — เข้าแล้วต้องตั้งรหัสใหม่ทันที';

    public function handle(): int
    {
        $user = User::where('email', User::loginEmail($this->argument('login')))->first();
        if (! $user) {
            $this->error('ไม่พบผู้ใช้');

            return self::FAILURE;
        }

        $this->line(MagicLoginController::make($user));
        $this->warn('ลิงก์ใช้ได้ครั้งเดียว ภายใน '.MagicLoginController::TTL_MINUTES.' นาที — ส่งให้เจ้าของบัญชีเท่านั้น');

        return self::SUCCESS;
    }
}
