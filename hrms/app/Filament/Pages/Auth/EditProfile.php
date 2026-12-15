<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Schemas\Components\Component;
use SensitiveParameter;

class EditProfile extends BaseEditProfile
{
    /**
     * บัญชีที่ถูกบังคับเปลี่ยนรหัส (รหัสชั่วคราวจาก HR / เข้าด้วย magic link) ไม่รู้รหัสปัจจุบัน
     * → ไม่ถามช่อง "รหัสผ่านปัจจุบัน" ในรอบนั้น (ยืนยันตัวตนผ่านช่องทางที่ HR ออกให้แล้ว)
     */
    protected function getCurrentPasswordFormComponent(): Component
    {
        $component = parent::getCurrentPasswordFormComponent();

        if ($this->getUser()->must_change_password) {
            $component->hidden()->required(false)->rules([])->currentPassword(false);
        }

        return $component;
    }

    // ตั้งรหัสผ่านใหม่สำเร็จ = ปลดสถานะ "ต้องเปลี่ยนรหัสผ่าน" (ดู ForcePasswordChange middleware)
    protected function mutateFormDataBeforeSave(#[SensitiveParameter] array $data): array
    {
        if (filled($data['password'] ?? null)) {
            $data['must_change_password'] = false;
        }

        return $data;
    }
}
