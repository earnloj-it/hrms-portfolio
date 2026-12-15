<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateAdmin extends Command
{
    protected $signature = 'hr:create-admin {email} {--name=ผู้ดูแลระบบ}';

    protected $description = 'สร้างบัญชี super_admin พร้อมรหัสผ่านชั่วคราว (เขียนลงไฟล์ ไม่แสดงบนจอ) และบังคับเปลี่ยนเมื่อเข้าครั้งแรก';

    public function handle(): int
    {
        if (User::where('email', $this->argument('email'))->exists()) {
            $this->error('มีบัญชีอีเมลนี้อยู่แล้ว');

            return self::FAILURE;
        }

        $password = Str::password(16, symbols: false);

        $user = User::create([
            'name' => $this->option('name'),
            'email' => $this->argument('email'),
            'password' => $password,
            'is_active' => true,
            'must_change_password' => true,
        ]);
        $user->assignRole('super_admin');

        // รหัสชั่วคราวไม่ออก stdout/log — เจ้าของบัญชีเปิดไฟล์อ่านเองแล้วลบทิ้ง
        $path = storage_path('app/private/first-admin-password.txt');
        @mkdir(dirname($path), 0700, true);
        file_put_contents($path, "email: {$user->email}\npassword: {$password}\n(ระบบบังคับเปลี่ยนรหัสเมื่อเข้าครั้งแรก — อ่านแล้วลบไฟล์นี้)\n");
        @chmod($path, 0600);

        $this->info("สร้างบัญชี {$user->email} แล้ว — รหัสผ่านชั่วคราวอยู่ที่ {$path}");

        return self::SUCCESS;
    }
}
