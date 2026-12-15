<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Rules;
use App\Models\PayPeriod;
use App\Support\HrRules;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * หน้าตั้งค่าตัวเลขของกฎบริษัท (สาย / ใบเตือน / OT / โบนัส) — ค่าเริ่มต้นตามเอกสารอยู่ที่ config/hr.php
 * จำนวนวันลาแก้ที่ "ประเภทการลา/โควตา" และวันหยุดแก้ที่ "ปฏิทินลาและวันหยุด"
 */
class CompanyRules extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?string $cluster = Rules::class;

    protected static ?string $navigationLabel = 'กฎบริษัท';

    protected static ?string $title = 'กฎบริษัท';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.company-rules';

    public ?array $data = [];

    /** หมวด => [คีย์ => [ป้าย, คำอธิบาย]] */
    private const FIELDS = [
        'รอบเวลาและทดลองงาน' => [
            'cutoff_day' => ['วันตัดยอดเวลาของเดือน', '25 = รอบ 26 เดือนก่อน – 25 เดือนนี้ · 0 = 1 – สิ้นเดือน (OT นับ 1 – สิ้นเดือนเสมอ)'],
            'probation_days' => ['ระยะทดลองงาน (วัน)', 'ใช้เมื่อพนักงานไม่ได้กรอกวันผ่านทดลองงาน'],
            'pay_days_per_month' => ['วันต่อเดือนสำหรับคิดค่าแรง', 'เงินเดือน ÷ ค่านี้ = ค่าแรงต่อวัน'],
            'pay_hours_per_day' => ['ชั่วโมงทำงานต่อวัน', null],
        ],
        'ช่วงเปลี่ยนผ่านจาก LegacyHR' => [
            'legacyhr_sync' => ['ดึงข้อมูลจาก LegacyHR ทุกวัน', 'ปิดเมื่อเริ่มใช้ระบบนี้จริง — ปิดแล้วระบบไม่รับข้อมูลจาก LegacyHR อีก และใบลาจาก LegacyHR ที่รออนุมัติจะอนุมัติในระบบนี้ได้'],
        ],
        'กรองและยืนยันสแกน (ข้อกำหนด 4.6)' => [
            'dup_window_minutes' => ['สแกนซ้ำภายใน (นาที) นับครั้งเดียว', 'S1 · 1 นาทีตาม LegacyHR (ข้อกำหนดเขียน 3 นาที)'],
            'lunch_scan_required' => ['ขาดสแกนพักกลางวันจุดใดจุดหนึ่ง = ขาดครึ่งวัน', 'ต้องมีสแกนออกพักและกลับเข้า (จุดละ ± ช่วงเวลารอบจุดสแกน) · ลาครึ่งวันไม่ตรวจ'],
            'scan_confirm' => ['ส่ง LINE ให้พนักงานยืนยันสแกนผิดปกติ (S2 S3 S5)', 'เริ่ม 1 ม.ค. 2570 · ปิดอยู่ = ใช้สแกนทุกรายการคำนวณตามเดิม'],
            'scan_tolerance_minutes' => ['สแกนใบหน้าห่างทุกจุดสแกนเกิน (นาที) ต้องยืนยัน', 'S2 · ระหว่างรอยืนยันไม่ใช้คำนวณ'],
            'lunch_min_minutes' => ['สแกนพักกลางวันห่างกันน้อยกว่า (นาที) ต้องยืนยัน', 'S3'],
            'confirm_sla_hours' => ['ไม่ตอบยืนยันภายใน (ชั่วโมง)', 'S6 · S3 ส่งหัวหน้างานยืนยันแทน · S5 ใช้ชั่วโมงที่คำนวณ'],
        ],
        'มาสายและใบเตือน (HR.008.01-2569)' => [
            'late_grace_minutes' => ['อนุโลมสายรวมต่อรอบ (นาที)', 'เกินจากนี้นับเป็นเวลาสายสะสมและหักเงิน'],
            'late_deduct_pay' => ['หักเงินตั้งแต่นาทีที่เกินอนุโลม', 'เงินเดือน ÷ วัน ÷ ชม. ÷ 60 × นาที ปัดเป็นบาท'],
            'late_warning_1' => ['ใบเตือนครั้งที่ 1 เมื่อสะสมครบ (นาที)', null],
            'late_warning_2' => ['ใบเตือนครั้งที่ 2 เมื่อสะสมครบ (นาที)', null],
            'late_warning_3' => ['ใบเตือนครั้งที่ 3 เมื่อสะสมครบ (นาที)', null],
            'late_serious' => ['ผิดร้ายแรงเมื่อสะสมครบ (นาที)', 'ไม่ได้รับการพิจารณาโบนัส'],
            'late_auto_propose' => ['ให้ระบบเสนอใบเตือนมาสายเองทุกคืน', 'เปิดเมื่อกะการทำงานของทุกคนถูกต้องแล้ว — ปิดอยู่ก็กดเสนอเองได้ที่หน้า สายสะสม / หักโบนัส'],
        ],
        'ทำเงินเดือน' => [
            'sso_percent' => ['ประกันสังคม หักลูกจ้าง (%)', 'คิดจากค่าจ้างที่จ่ายจริง ไม่รวม OT ปัดเป็นบาท'],
            'sso_wage_min' => ['ฐานค่าจ้างประกันสังคมต่ำสุด (บาท)', null],
            'sso_wage_max' => ['ฐานค่าจ้างประกันสังคมสูงสุด (บาท)', '17,500 ตั้งแต่ 1 ม.ค. 2569 · เป็น 20,000 ตั้งแต่ปี 2572'],
            'welfare_fund_amount' => ['กองทุนสงเคราะห์ลูกจ้าง หักลูกจ้าง (บาทต่อเดือน)', 'ยอดเริ่มต้นของทุกคนที่ติ๊กรายการนี้ · คนที่ใส่ยอดรายคนใช้ยอดนั้นแทน · 0 = ยังไม่หัก'],
            'pnd3_percent' => ['ภงด.3 หัก ณ ที่จ่าย (% ของรายรับ)', 'ใช้กับคนที่ติ๊ก ภงด. แบบ ภงด.3 · ภงด.1 ใส่ยอดรายคน'],
            'guarantee_ot_percent' => ['หักประกันผลงาน (% ของค่า OT)', '0 = ไม่หัก · คนที่ใส่ยอดประจำเองใช้ยอดนั้นแทน'],
        ],
        'ค่าล่วงเวลา (ทดลองใช้ 11/09/2569)' => [
            'ot_scan_min_minutes' => ['ตารางเวลา: อยู่หลังเลิกกะตั้งแต่ (นาที) จึงแสดงเป็น OT ตามสแกน', 'ไม่มีผลกับเงิน — เงิน OT คิดจากใบขอที่อนุมัติแล้วเท่านั้น'],
            'ot_base_cap' => ['ฐานเงินเดือนสูงสุดที่ใช้คิด OT (บาท)', 'ใช้เงินเดือนจริง แต่ไม่เกินค่านี้'],
            'ot_ceiling_general' => ['เพดาน เงินเดือน + OT พนักงานทั่วไป (บาท)', null],
            'ot_ceiling_senior' => ['เพดาน เงินเดือน + OT กลุ่ม Draft / วิศวกร / หัวหน้างาน (บาท)', null],
            'drv_am_tenure_days' => ['OT เช้าพนักงานขับรถ: ทำงานครบ (วัน)', 'ข้อกำหนด 4.7 D2'],
            'drv_am_rate' => ['OT เช้าพนักงานขับรถ: เหมาจ่าย (บาท/วัน)', 'ประกาศ PB-2567-003 · สแกนก่อน 07:00 + สแกนอีกครั้งก่อน 08:00 + สแกนเลิกงาน'],
            'ot_holiday_x2_monthly' => ['ตัวคูณจ่ายจริงของ OT วันหยุด x2 (รายเดือน)', '1 = จ่ายเพิ่ม 1 เท่า เพราะค่าจ้างวันหยุดอยู่ในเงินเดือนแล้ว'],
        ],
        'โบนัส — มาสาย (HR.009.01-2569 ข้อ 1)' => [
            'bonus_late_1' => ['ใบเตือนมาสายครั้งที่ 1 หัก (เดือน)', null],
            'bonus_late_2' => ['ใบเตือนมาสายครั้งที่ 2 หัก (เดือน)', null],
            'bonus_late_3' => ['ใบเตือนมาสายครั้งที่ 3 หัก (เดือน)', null],
        ],
        'โบนัส — ใบเตือนเรื่องอื่น (ข้อ 2)' => [
            'bonus_misconduct_percent' => ['หักต่อ 1 ใบเตือน (%)', null],
            'bonus_misconduct_repeat_percent' => ['ครั้งที่ 2 เรื่องเดียวกัน หักเพิ่ม (%)', null],
            'bonus_misconduct_void_count' => ['ไม่พิจารณาโบนัสเมื่อเรื่องเดียวกันครบ (ครั้ง)', null],
        ],
        'โบนัส — วันลารวม (ข้อ 3) และลากิจไม่รับเงิน (ระเบียบ 5.4.3)' => [
            'bonus_leave_from_1' => ['ขั้นที่ 1 ตั้งแต่ (วัน)', null], 'bonus_leave_months_1' => ['ขั้นที่ 1 หัก (เดือน)', null],
            'bonus_leave_from_2' => ['ขั้นที่ 2 ตั้งแต่ (วัน)', null], 'bonus_leave_months_2' => ['ขั้นที่ 2 หัก (เดือน)', null],
            'bonus_leave_from_3' => ['ขั้นที่ 3 ตั้งแต่ (วัน)', null], 'bonus_leave_months_3' => ['ขั้นที่ 3 หัก (เดือน)', null],
            'bonus_leave_max' => ['วันลาสูงสุดที่เอกสารกำหนด (วัน)', 'เกินจากนี้ติดธงให้ผู้บริหารพิจารณา'],
            'bonus_unpaid_personal_max' => ['ลากิจไม่รับเงินไม่เกิน (วัน/ปี)', 'เกินจากนี้ไม่พิจารณาโบนัส'],
        ],
    ];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('rule.view') ?? false;
    }

    public function canManage(): bool
    {
        return auth()->user()->can('rule.manage');
    }

    public function mount(): void
    {
        $this->form->fill(app(HrRules::class)->all());
    }

    public function form(Schema $schema): Schema
    {
        $sections = [];
        foreach (self::FIELDS as $heading => $fields) {
            $components = [];
            foreach ($fields as $key => [$label, $help]) {
                $components[] = is_bool(config("hr.rules.{$key}"))
                    ? Toggle::make($key)->label($label)->helperText($help)->inline(false)
                    : TextInput::make($key)->label($label)->helperText($help)->numeric()->minValue(0)->required()
                        ->suffix('ค่าตามเอกสาร '.config("hr.rules.{$key}"));
            }
            $sections[] = Section::make($heading)->columns(2)->schema($components);
        }

        // เลือกวันที่ → ฟอร์มแสดงค่าที่มีผล ณ วันนั้น แล้วบันทึกเป็นค่าที่เริ่มมีผลวันนั้น
        array_unshift($sections, Section::make('วันที่มีผล')->schema([
            DatePicker::make('effective_from')->label('ให้ค่าที่แก้มีผลตั้งแต่วันที่')->native(false)->displayFormat('d/m/Y')->live()
                ->helperText('เว้นว่าง = แก้ค่าที่ใช้อยู่ตอนนี้ · ใส่วันที่ = ค่าก่อนวันนั้นคงเดิม')
                ->afterStateUpdated(fn (?string $state) => $this->form->fill(
                    app(HrRules::class)->all($state ? CarbonImmutable::parse($state) : null) + ['effective_from' => $state])),
        ]));

        return $schema->components($sections)->statePath('data')->disabled(! $this->canManage());
    }

    public function save(): void
    {
        abort_unless($this->canManage(), 403);

        $state = $this->form->getState();
        app(HrRules::class)->save($state, empty($state['effective_from']) ? null : CarbonImmutable::parse($state['effective_from'])->toDateString());
        // เปลี่ยนวันตัดยอด → งวดที่ยังเปิดอยู่ต้องขยับตาม
        $moved = PayPeriod::realignOpen();

        Notification::make()->title('บันทึกกฎบริษัทแล้ว')
            ->body($moved ? "ปรับวันที่ของงวดที่ยังเปิดอยู่ {$moved} งวดให้ตรงรอบตัดยอด" : null)->success()->send();
    }
}
