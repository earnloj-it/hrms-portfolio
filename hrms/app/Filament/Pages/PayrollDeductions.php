<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\EditsDeductions;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Support\EditMode;
use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\PayrollInput;
use App\Services\PayrollService;
use App\Support\Deductions;
use App\Support\HrRules;
use App\Support\ThaiDate;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * ตารางรวม "ใครหักอะไร": แถว = พนักงาน, คอลัมน์ = รายการหักของบริษัท — ติ๊ก + ยอดประจำ + ตัวเลขของเดือน
 * บันทึกทีละช่องโดยไม่วาดหน้าใหม่ (ตาราง ~80 คน × 10 รายการ) — ดู EditsDeductions
 */
class PayrollDeductions extends Page
{
    use EditsDeductions;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'ดูข้อมูล: พนักงาน';

    protected static ?string $navigationLabel = 'รายการหักรายคน';

    protected static ?string $title = 'รายการหักรายคน';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.payroll-deductions';

    #[Url]
    public string $month = '';

    /** โหมดแก้ไข (เมนู "รายการหักและเงินกู้") — ดู EditMode; โหมดดูทุกช่องถูกล็อก */
    #[Url(except: false)]
    public bool $edit = false;

    /** เปลี่ยนเมื่อแก้ทั้งคอลัมน์ เพื่อให้ช่องในตารางถูกสร้างใหม่จากค่าที่บันทึกแล้ว */
    public int $version = 0;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('deduction.view') ?? false;
    }

    public static function getNavigationItems(): array
    {
        return EditMode::navigation(parent::getNavigationItems(), static::getRouteName(),
            NavigationItem::make('รายการหักและเงินกู้')->group('แก้ไขข้อมูล')->icon(Heroicon::OutlinedPencilSquare)->sort(3)
                ->url(static::getUrl(['edit' => 1]))
                ->visible(fn () => auth()->user()->can('deduction.manage')));
    }

    public function mount(): void
    {
        $this->month = $this->deductionMonth()->format('Y-m');
    }

    public function canManage(): bool
    {
        return $this->edit && auth()->user()->can('deduction.manage');
    }

    protected function afterDeductionEdit(): void
    {
        $this->skipRender();
    }

    /** @return Collection<int, array{employee: Employee, state: array, inputs: Collection, issued: bool, balances: Collection}> */
    public function rows(): Collection
    {
        $month = $this->deductionMonth();
        $payroll = app(PayrollService::class);

        return $payroll->roster(auth()->user(), $month->year, $month->month)->get()
            ->sortBy(fn (Employee $e) => ($e->department?->code ?? 'zzz').'|'.$e->employee_code)->values()
            ->map(fn (Employee $e) => [
                'employee' => $e,
                'state' => Deductions::state($e),
                'inputs' => $e->payrollInputs->pluck('value', 'kind'),
                'issued' => $e->payslips->contains(fn ($p) => $p->year === $month->year && $p->month === $month->month),
                'balances' => $payroll->balances($e),
            ]);
    }

    /** คำอธิบายใต้หัวคอลัมน์ */
    public function hints(): array
    {
        $rules = app(HrRules::class);
        $percent = fn (string $key) => rtrim(rtrim(number_format((float) $rules->get($key), 2), '0'), '.').'%';

        return [
            'tax' => 'ภงด.3 = '.$percent('pnd3_percent').' · ภงด.1 ใส่ยอด',
            'sso' => $percent('sso_percent').' ระบบคิด',
            'welfare' => (float) $rules->get('welfare_fund_amount') > 0 ? 'ว่าง = '.$this->welfareDefault().' บาท' : 'ว่าง = ยังไม่หัก',
            'electric' => 'บาท · เดือนนี้',
            'material' => 'บาท · เดือนนี้',
            'slf' => 'บาท · ประจำ',
            'absence' => 'วันขาด · เดือนนี้',
            'loan' => 'บาท · ประจำ',
            'guarantee' => 'ว่าง = '.$percent('guarantee_ot_percent').' ของ OT',
            'other' => 'บาท · เดือนนี้',
        ];
    }

    /** ยอดกองทุนสงเคราะห์ลูกจ้างเริ่มต้นของบริษัท (บาท/เดือน) — ใช้เป็น placeholder ของช่องรายคน */
    public function welfareDefault(): string
    {
        return rtrim(rtrim(number_format((float) app(HrRules::class)->get('welfare_fund_amount'), 2), '0'), '.');
    }

    public function employeeUrl(int $id): string
    {
        // แท็บเงินเดือนเห็นเฉพาะผู้มีสิทธิ์ salary.view — คนอื่นไปหน้าข้อมูลพนักงาน
        return auth()->user()->can('salary.view')
            ? EmployeeResource::getUrl('pay', ['record' => $id, 'month' => $this->month])
            : EmployeeResource::getUrl('view', ['record' => $id]);
    }

    /** ติ๊ก/เอาออก ทั้งคอลัมน์ (ทุกคนในตารางของเดือนนี้) */
    public function tickAll(string $kind, bool $on): void
    {
        abort_unless($this->canManage() && isset(Deductions::KINDS[$kind]), 403);
        $month = $this->deductionMonth();
        $ids = app(PayrollService::class)->roster(auth()->user(), $month->year, $month->month)->pluck('employees.id');
        foreach ($ids as $id) {
            EmployeeDeduction::firstOrNew(['employee_id' => $id, 'kind' => $kind])->fill(['enabled' => $on])->save();
        }
        $this->version++;
        Notification::make()->title(($on ? 'ติ๊ก ' : 'เอาติ๊กออก ').Deductions::KINDS[$kind]['label'].' '.$ids->count().' คน')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('payroll')->label('ทำเงินเดือน / สลิป')->icon('heroicon-o-banknotes')->color('gray')
                ->visible(fn () => PayrollRun::canAccess())
                ->url(fn () => PayrollRun::getUrl(['month' => $this->month])),
            Action::make('copy')->label('คัดลอกยอดจากเดือนก่อน')->icon('heroicon-o-document-duplicate')->color('gray')
                ->visible(fn () => $this->canManage())
                ->requiresConfirmation()
                ->modalHeading(fn () => 'คัดลอกยอดรายเดือนมาใส่ '.ThaiDate::label('month', $this->month))
                ->modalDescription('คัดลอก ค่าไฟ / คืนค่าวัสดุ-ค่าบัตร / อื่นๆ ของเดือนก่อนหน้า มาใส่เฉพาะช่องที่เดือนนี้ยังว่าง (ไม่ทับตัวเลขที่ใส่แล้ว ไม่คัดลอกวันขาดงาน และข้ามคนที่ออกสลิปเดือนนี้แล้ว)')
                ->action(function () {
                    abort_unless($this->canManage(), 403);
                    $count = $this->copyFromPreviousMonth();
                    $this->version++;
                    Notification::make()->title("คัดลอกแล้ว {$count} ช่อง")->success()->send();
                }),
        ];
    }

    private function copyFromPreviousMonth(): int
    {
        $month = $this->deductionMonth();
        $previous = $month->subMonth();
        $count = 0;
        foreach ($this->rows()->where('issued', false) as $row) {
            $old = PayrollInput::where(['employee_id' => $row['employee']->id, 'year' => $previous->year, 'month' => $previous->month])
                ->whereIn('kind', array_diff(Deductions::monthlyKinds(), ['absence']))->get();
            foreach ($old as $input) {
                if (! $row['inputs']->has($input->kind)) {
                    PayrollInput::create(['employee_id' => $input->employee_id, 'year' => $month->year, 'month' => $month->month, 'kind' => $input->kind, 'value' => $input->value]);
                    $count++;
                }
            }
        }

        return $count;
    }
}
