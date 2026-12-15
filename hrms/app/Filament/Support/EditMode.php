<?php

namespace App\Filament\Support;

use Filament\Navigation\NavigationItem;

use function Filament\Support\original_request;

/**
 * โหมดแก้ไข (?edit=1): หน้าเดียวกันเปิดได้ 2 ทาง — เมนูกลุ่ม "ดูข้อมูล" (อ่านอย่างเดียว ไม่มีปุ่มแก้) กับเมนูกลุ่ม "แก้ไขข้อมูล"/"ตั้งค่า"
 * หน้าที่ใช้ประกาศ `#[Url] public bool $edit = false;` แล้วให้สิทธิ์แก้ = สิทธิ์เดิม && $this->edit
 */
class EditMode
{
    /** หน้าที่กำลังเปิดอยู่ในโซนแก้ไขหรือไม่ (ใช้ตอนวาดหน้าแรกเท่านั้น: แถบเตือน + เมนูที่กำลังเลือก) */
    public static function on(): bool
    {
        return original_request()->boolean('edit') || original_request()->routeIs('filament.admin.*.edit', 'filament.admin.*.create');
    }

    /**
     * @param  array<NavigationItem>  $read  เมนูเดิมของหน้า (กลุ่มดูข้อมูล)
     * @return array<NavigationItem> เมนูดู + เมนูแก้ไขของหน้าเดียวกัน
     */
    public static function navigation(array $read, string $routes, NavigationItem $edit): array
    {
        $here = fn () => original_request()->routeIs($routes);

        return [
            ...array_map(fn (NavigationItem $item) => $item->isActiveWhen(fn () => $here() && ! self::on()), $read),
            $edit->isActiveWhen(fn () => $here() && self::on()),
        ];
    }
}
