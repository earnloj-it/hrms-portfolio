<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Employees\EmployeeResource;
use App\Services\PayrollService;
use App\Support\ThaiDate;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/** ทำเงินเดือนของเดือน: ดูสลิปร่างทุกคน → ออกสลิป (ตัวเลขนิ่ง) → พิมพ์ทุกคน — เฉพาะ salary.view / salary.manage */
class PayrollRun extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    // ระบบไม่ทำเงินเดือน (แบบหน้าจอ ธ.ค. 2569): ซ่อนจากเมนู เก็บหน้าและข้อมูลไว้ — เปิดด้วย URL ได้เฉพาะผู้มีสิทธิ์เดิม
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'ทำเงินเดือน / สลิป';

    protected static ?string $title = 'ทำเงินเดือน / สลิป';

    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'payroll';

    protected string $view = 'filament.pages.payroll-run';

    #[Url]
    public string $month = '';

    private ?Collection $rowsCache = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('salary.view') ?? false;
    }

    public function mount(): void
    {
        $this->month = $this->start()->format('Y-m');
    }

    public function start(): CarbonImmutable
    {
        return rescue(fn () => CarbonImmutable::createFromFormat('!Y-m', $this->month), null, false) ?: CarbonImmutable::today()->startOfMonth();
    }

    public function updatedMonth(): void
    {
        $this->rowsCache = null;
    }

    public function rows(): Collection
    {
        return $this->rowsCache ??= app(PayrollService::class)->forMonth(auth()->user(), $this->start()->year, $this->start()->month);
    }

    public function employeeUrl(int $id): string
    {
        return EmployeeResource::getUrl('pay', ['record' => $id, 'month' => $this->month]);
    }

    protected function getHeaderActions(): array
    {
        $canManage = fn () => auth()->user()->can('salary.manage');
        $label = fn () => ThaiDate::label('month', $this->month);

        return [
            Action::make('deductions')->label('รายการหักรายคน')->icon('heroicon-o-clipboard-document-check')->color('gray')
                ->url(fn () => PayrollDeductions::getUrl(['month' => $this->month])),
            Action::make('print')->label('พิมพ์สลิปทุกคน')->icon('heroicon-o-printer')->color('gray')
                ->url(fn () => route('payslips.print', ['month' => $this->month]), shouldOpenInNewTab: true),
            Action::make('issue')->label('ออกสลิปเดือนนี้')->icon('heroicon-o-check-badge')
                ->visible(fn () => $canManage() && $this->rows()->contains(fn (array $row) => $row['slip']['status'] === 'draft' && $row['slip']['salary'] !== null))
                ->requiresConfirmation()
                ->modalHeading(fn () => 'ออกสลิป '.$label())
                ->modalDescription('ตัวเลขของเดือนนี้จะนิ่ง ไม่เปลี่ยนตามการแก้เงินเดือนหรือเวลาทีหลัง และยอด กยศ. / คืนเงินยืม / ประกันผลงานจะถูกตัดตามสลิป — ยกเลิกการออกได้ถ้าต้องแก้')
                ->action(function () {
                    abort_unless(auth()->user()->can('salary.manage'), 403);
                    $count = app(PayrollService::class)->issue(auth()->user(), $this->start()->year, $this->start()->month);
                    $this->rowsCache = null;
                    Notification::make()->title("ออกสลิปแล้ว {$count} คน")->success()->send();
                }),
            Action::make('reopen')->label('ยกเลิกการออกสลิป')->icon('heroicon-o-arrow-uturn-left')->color('danger')
                ->visible(fn () => $canManage() && $this->rows()->contains(fn (array $row) => $row['slip']['status'] === 'issued'))
                ->requiresConfirmation()
                ->modalHeading(fn () => 'ยกเลิกการออกสลิป '.$label())
                ->modalDescription('สลิปของเดือนนี้กลับเป็นฉบับร่าง (คำนวณใหม่จากข้อมูลปัจจุบัน) และยอด กยศ. / คืนเงินยืม / ประกันผลงานที่ตัดไปในเดือนนี้จะคืนกลับ')
                ->action(function () {
                    abort_unless(auth()->user()->can('salary.manage'), 403);
                    $count = app(PayrollService::class)->reopen(auth()->user(), $this->start()->year, $this->start()->month);
                    $this->rowsCache = null;
                    Notification::make()->title("ยกเลิกแล้ว {$count} ใบ")->success()->send();
                }),
        ];
    }
}
