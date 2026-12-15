<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Filament\Concerns\EditsDeductions;
use App\Filament\Pages\PayrollDeductions;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\Employees\Pages\Concerns\EmployeeSubPage;
use App\Filament\Resources\Employees\RelationManagers\PayItemsRelationManager;
use App\Filament\Resources\Employees\RelationManagers\SalariesRelationManager;
use App\Services\PayrollService;
use App\Support\Deductions;
use App\Support\HrRules;
use BackedEnum;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;

/** หน้าย่อย 6/6 — เงินเดือน: สลิปของเดือน + ช่องติ๊กรายการหักของคนนี้ (EditsDeductions) + อัตราเงินเดือน + รายการรับประจำ — เฉพาะ salary.view */
class EmployeePay extends ViewRecord
{
    use EditsDeductions;
    use EmployeeSubPage;

    protected static string $resource = EmployeeResource::class;

    protected static ?string $navigationLabel = 'เงินเดือน';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    #[Url]
    public string $month = '';

    public static function canAccess(array $parameters = []): bool
    {
        return parent::canAccess($parameters) && (auth()->user()?->can('salary.view') ?? false);
    }

    protected function managers(): array
    {
        return [SalariesRelationManager::class, PayItemsRelationManager::class];
    }

    /** แก้อัตราเงินเดือน/รายการแล้ว ให้สลิปด้านบนคำนวณใหม่ */
    #[On('pay-changed')]
    public function refreshSlip(): void {}

    public function content(Schema $schema): Schema
    {
        $start = $this->deductionMonth();
        $this->month = $start->format('Y-m');
        $employee = $this->record->load(['salaries', 'payItems.payItem', 'payslips', 'department', 'position', 'deductions', 'payrollInputs']);
        $payroll = app(PayrollService::class);
        $rules = app(HrRules::class);
        $slip = $payroll->slip($employee, $start->year, $start->month);
        $percent = fn (string $key) => rtrim(rtrim(number_format((float) $rules->get($key), 2), '0'), '.').'%';

        return $schema->components([
            View::make('filament.resources.employees.pay')->viewData([
                'page' => $this,
                'employee' => $employee,
                'slip' => $slip,
                'balances' => $payroll->balances($employee),
                'state' => Deductions::state($employee),
                'inputs' => $employee->payrollInputs->where('year', $start->year)->where('month', $start->month)->pluck('value', 'kind'),
                // ยอดที่หักจริงในสลิปเดือนนี้ แยกตามรายการ
                'charged' => collect(Deductions::KINDS)->map(fn (array $kind) => round(collect($slip['lines'])->where('side', 'deduction')->whereIn('code', $kind['codes'])->sum('amount'), 2)),
                'rates' => ['sso' => $percent('sso_percent'), 'welfare' => rtrim(rtrim(number_format((float) $rules->get('welfare_fund_amount'), 2), '0'), '.'), 'pnd3' => $percent('pnd3_percent'), 'guarantee' => $percent('guarantee_ot_percent'),
                    'sso_min' => number_format((float) $rules->get('sso_wage_min')), 'sso_max' => number_format((float) $rules->get('sso_wage_max')), 'welfare_on' => (float) $rules->get('welfare_fund_amount') > 0],
                'can' => auth()->user()->can('deduction.manage'),
                'matrixUrl' => PayrollDeductions::getUrl(['month' => $this->month]),
                'printUrl' => route('payslips.print', ['month' => $this->month, 'employee' => $employee->id]),
            ]),
            $this->getRelationManagersContentComponent(),
        ]);
    }
}
