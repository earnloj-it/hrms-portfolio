<?php

namespace App\Filament\Pages;

use App\Legacyhr\BridgeController;
use App\Legacyhr\SyncRun;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use UnitEnum;

/** ดูผลการดึงข้อมูลจาก LegacyHR รายวัน (ชั่วคราว — docs/legacyhr-bridge.md); เมนูหายเองเมื่อปิดสวิตช์ */
class LegacyhrSync extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowDownOnSquareStack;

    protected static string|UnitEnum|null $navigationGroup = 'ตั้งค่า';

    protected static ?string $navigationLabel = 'ดึงจาก LegacyHR';

    protected static ?string $title = 'การดึงข้อมูลจาก LegacyHR';

    protected static ?int $navigationSort = 9;

    protected string $view = 'filament.pages.legacyhr-sync';

    public static function canAccess(): bool
    {
        return (auth()->user()?->can('rule.view') ?? false) && BridgeController::enabled();
    }

    /** @return Collection<string, ?SyncRun> ผลล่าสุดของแต่ละส่วน */
    public function latest(): Collection
    {
        return collect(SyncRun::PARTS)->map(fn (string $label, string $part) => SyncRun::where('part', $part)->latest('id')->first());
    }

    /** @return Collection<int, SyncRun> รายการที่มีเรื่องให้ HR ดู (ล้มเหลว/มีหมายเหตุ) 14 วันล่าสุด */
    public function attention(): Collection
    {
        return SyncRun::where('created_at', '>=', now()->subDays(14))
            ->where(fn ($query) => $query->where('ok', false)->orWhere(fn ($q) => $q->whereNotNull('message')->where('message', '!=', '')))
            ->latest('id')->limit(300)->get()
            // เรื่องเดิมที่ขึ้นทุกวันแสดงครั้งเดียว (ครั้งล่าสุด)
            ->unique(fn (SyncRun $run) => $run->part.'|'.$run->message)->take(40)->values();
    }
}
