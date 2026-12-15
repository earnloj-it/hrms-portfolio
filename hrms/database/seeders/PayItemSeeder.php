<?php

namespace Database\Seeders;

use App\Models\PayItem;
use Illuminate\Database\Seeder;

/**
 * รายการรับ–หักตั้งต้น = ที่ตั้งไว้ใน LegacyHR ณ 17 ก.ย. 2026 (docs/02-legacyhr-payroll-config.md ข้อ 5)
 * สร้างเฉพาะรหัสที่ยังไม่มี. is_taxable: LegacyHR ระบุ "- ภาษี" (ไม่นำไปคิดภาษี) เฉพาะบางตัว
 * is_sso_base ยังไม่ได้ตั้ง (LegacyHR หน้า summary ไม่บอก) — รอบัญชียืนยันรายตัวก่อนเริ่ม shadow payroll
 */
class PayItemSeeder extends Seeder
{
    public function run(): void
    {
        // [code, name, name_en, side, calc_type, is_taxable]
        $items = [
            ['ST0001', 'ค่าตำแหน่ง', 'Position Value', 'income', 'constant', true],
            ['ST0004', 'ค่าครองชีพ', 'Cost of Living', 'income', 'constant', true],
            ['ST0006', 'ค่าวิชาชีพ', 'Professional Fee', 'income', 'constant', true],
            ['ST0009', 'ค่าเดินทาง', 'Travel Expenses', 'income', 'period', true],
            ['ST0010', 'ค่าโทรศัพท์', 'Phone Bill', 'income', 'period', true],
            ['ST0011', 'เบี้ยขยัน', 'Diligent Allowance', 'income', 'period', true],
            ['ST0012', 'โบนัส', 'Bonus', 'income', 'period', true],
            ['ST0013', 'เงินได้อื่นๆ', 'Other Income', 'income', 'period', false],
            ['ST0014', 'Incentive', 'Incentive', 'income', 'period', true],
            ['ST0017', 'คอมมิชชั่น', 'Commission', 'income', 'period', true],
            ['ST0030', 'ภาษีบริษัทจ่ายให้', 'Tax Company Provided', 'income', 'period', false],
            ['ST0036', 'สาย', null, 'income', 'auto', true],
            ['petty_cash', 'เงินสดย่อย', 'Petty Cash', 'income', 'auto', true],
            ['severance_pay', 'เงินชดเชยลาออก', 'Severance Pay', 'income', 'auto', false],
            ['severance_extended', 'เงินค่าตกใจ', 'Severance Extended', 'income', 'auto', false],

            ['social_insurance', 'ประกันสังคม', 'SSO', 'deduction', 'auto', true],
            ['tax', 'ภาษี', 'Tax', 'deduction', 'auto', true],
            ['resign_tax', 'ภาษีลาออก', 'Resignment Tax', 'deduction', 'auto', true],
            ['nvat', 'หัก ณ ที่จ่าย', 'Withholding Tax', 'deduction', 'auto', true],
            ['provident', 'กองทุนสำรองเลี้ยงชีพ', 'Provident Fund', 'deduction', 'fund', true],
            ['provident2', 'กองทุนสำรองเลี้ยงชีพ 2', 'Provident Fund 2', 'deduction', 'fund', true],
            ['provident3', 'กองทุนสำรองเลี้ยงชีพ 3', 'Provident Fund 3', 'deduction', 'fund', true],
            ['employee_welfare_fund', 'กองทุนสงเคราะห์ลูกจ้าง', 'Employee Welfare Fund', 'deduction', 'fund', true],
            ['ST0002', 'ยืมเงินชำระเป็นงวด', 'Borrowing', 'deduction', 'loan', true],
            ['ST0003', 'ชำระค่าเสียหาย', 'Damages', 'deduction', 'loan', true],
            ['ST0043', 'เงินค่าทำบัตร', null, 'deduction', 'loan', true],
            ['work_insurance', 'เงินประกันการทำงาน', 'Work Insurance', 'deduction', 'loan', true],
            ['ST0005', 'กองทุนกู้ยืม กยศ.', 'Loan Fund', 'deduction', 'period', true],
            ['ST0007', 'เงินหักกรมบังคับคดี', 'Legal Execution Department', 'deduction', 'period', true],
            ['ST0008', 'ค่าปรับ', 'Fine', 'deduction', 'period', true],
            ['ST0015', 'ค่าชุดพนักงาน', 'Uniform Fee', 'deduction', 'period', true],
            ['ST0016', 'เงินหักอื่นๆ', 'Other Expense', 'deduction', 'period', true],
            ['ST0031', 'คืนเงินประกัน/ยืม', null, 'deduction', 'period', true],
            ['ST0032', 'ขาด ลา มาสาย', null, 'deduction', 'period', true],
            ['ST0033', 'วัสดุสโตร์/บัตร', null, 'deduction', 'period', true],
            ['ST0034', 'หักเงินประกัน', null, 'deduction', 'period', true],
            ['ST0035', 'หักค่าไฟ', null, 'deduction', 'period', true],
            ['ST0039', 'ค่าไฟ', null, 'deduction', 'period', true],
            ['ST0040', 'ขาด-ลา-มาสาย', null, 'deduction', 'period', true],
            ['ST0041', 'หักคืนเงินยืม', null, 'deduction', 'period', true],
        ];

        foreach ($items as [$code, $name, $nameEn, $side, $calcType, $taxable]) {
            PayItem::firstOrCreate(['code' => $code], [
                'name' => $name, 'name_en' => $nameEn, 'side' => $side, 'calc_type' => $calcType, 'is_taxable' => $taxable,
            ]);
        }
    }
}
