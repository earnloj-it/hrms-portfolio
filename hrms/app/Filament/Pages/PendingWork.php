<?php

namespace App\Filament\Pages;

use App\Filament\Resources\LeaveRequests\LeaveRequestResource;
use App\Filament\Resources\OtRequests\OtRequestResource;
use App\Filament\Resources\TimeAdjustments\TimeAdjustmentResource;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * งานค้าง — ทางเข้าเดียวของการอนุมัติ / ไม่อนุมัติ / ยกเลิก / คีย์แทน / แก้คำขอ (ใบลา, OT, ปรับเวลา)
 * ใช้ตารางเดียวกับทะเบียนของแต่ละประเภท แต่ปุ่มดำเนินการขึ้นเฉพาะหน้านี้ (ApprovalActions) — ทะเบียนเป็นหน้าอ่านอย่างเดียว
 */
class PendingWork extends Page implements HasTable
{
    use InteractsWithTable;

    public const KINDS = [
        'leave' => ['label' => 'ใบลา', 'resource' => LeaveRequestResource::class],
        'ot' => ['label' => 'คำขอ OT', 'resource' => OtRequestResource::class],
        'adjust' => ['label' => 'คำขอปรับเวลา', 'resource' => TimeAdjustmentResource::class],
    ];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static string|UnitEnum|null $navigationGroup = 'งานประจำวัน';

    protected static ?string $navigationLabel = 'งานค้าง';

    protected static ?string $title = 'งานค้าง';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.pending-work';

    /** ประเภทที่กำลังดู — สลับด้วยลิงก์ (โหลดหน้าใหม่) เพราะแต่ละประเภทใช้คอลัมน์คนละชุด */
    #[Url]
    public string $kind = 'leave';

    /** @return array<string, array{label: string, resource: class-string, count: int}> ประเภทที่ผู้ใช้อนุมัติได้ + จำนวนที่รอ "ฉัน" */
    public static function kinds(): array
    {
        $user = auth()->user();

        return collect(self::KINDS)
            ->filter(fn (array $kind, string $module) => $user?->can("{$module}.approve") || $user?->can("{$module}.manage"))
            ->map(fn (array $kind) => $kind + ['count' => $kind['resource']::getModel()::awaiting($user)->count()])
            ->all();
    }

    public static function canAccess(): bool
    {
        return self::kinds() !== [];
    }

    public static function getNavigationBadge(): ?string
    {
        return array_sum(array_column(self::kinds(), 'count')) ?: null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);   // mount นี้รันก่อนตัวตรวจสิทธิ์ของ Filament — คนที่ไม่มีงานอนุมัติจะไม่มี kind ให้เลือก
        $this->kind = isset(self::kinds()[$this->kind]) ? $this->kind : array_key_first(self::kinds());
    }

    public function table(Table $table): Table
    {
        $resource = self::kinds()[$this->kind]['resource'];

        return $resource::table($table)->query($resource::getEloquentQuery());
    }

    protected function getHeaderActions(): array
    {
        $kind = self::kinds()[$this->kind];

        return [
            Action::make('create')->label('คีย์'.$kind['label'])->icon('heroicon-o-plus')
                ->url($kind['resource']::getUrl('create'))
                ->visible($kind['resource']::canCreate()),
        ];
    }
}
