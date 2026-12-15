<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\EmployeeDeduction;

/**
 * รายการหักของบริษัท (ตามหัวคอลัมน์ในแผ่นเงินเดือนเดิม + อื่นๆ) และ "ใครหักอะไร"
 *
 *  type   auto      ติ๊กอย่างเดียว ระบบคิดยอด (ประกันสังคม, กองทุนสงเคราะห์ลูกจ้าง)
 *         tax       ติ๊ก + แบบ: ภงด.3 = % ของรายรับ | ภงด.1 = ยอดประจำที่ใส่
 *         monthly   ติ๊ก + คีย์ยอดของแต่ละเดือน (ค่าไฟ, คืนค่าวัสดุ/ค่าบัตร, อื่นๆ)
 *         days      ติ๊ก + คีย์วันขาดงานของแต่ละเดือน (สาย + ลาไม่รับค่าจ้าง ระบบคิดเอง)
 *         fixed     ติ๊ก + ยอดประจำต่อเดือน, มียอดรวม/ยอดคงเหลือได้ (กยศ., คืนเงินยืม)
 *         guarantee ติ๊ก + ยอดประจำ (ว่าง = % ของ OT ตามกฎบริษัท), มีเป้าสะสมได้
 *  default  ค่าของคนที่ยังไม่เคยตั้ง (ไม่มีแถวใน employee_deductions)
 *  codes    รหัสบรรทัดในสลิปของรายการนี้
 *  group    ช่องที่แสดงบนสลิป/ทะเบียนเงินเดือน — "คืนเงินยืม" กับ "ประกันผลงาน" ติ๊กแยกกัน แต่พิมพ์รวมเป็น "คืนเงินยืม/ประกัน"
 */
class Deductions
{
    public const KINDS = [
        'tax' => ['label' => 'ภงด.1/3', 'type' => 'tax', 'default' => false, 'codes' => ['tax'], 'group' => 'tax'],
        'sso' => ['label' => 'ประกันสังคม', 'type' => 'auto', 'default' => true, 'codes' => ['social_insurance'], 'group' => 'sso'],
        'welfare' => ['label' => 'กองทุนสงเคราะห์ลูกจ้าง', 'type' => 'flat', 'default' => true, 'codes' => ['welfare_fund'], 'group' => 'welfare'],
        'electric' => ['label' => 'ค่าไฟ', 'type' => 'monthly', 'default' => false, 'codes' => ['electric'], 'group' => 'electric'],
        'material' => ['label' => 'คืนค่าวัสดุ/ค่าบัตร', 'type' => 'monthly', 'default' => false, 'codes' => ['material'], 'group' => 'material'],
        'slf' => ['label' => 'กยศ.', 'type' => 'fixed', 'default' => false, 'codes' => ['slf'], 'group' => 'slf'],
        'absence' => ['label' => 'ขาด-ลา-มาสาย', 'type' => 'days', 'default' => true, 'codes' => ['late', 'unpaid_leave', 'absent'], 'group' => 'absence'],
        'loan' => ['label' => 'คืนเงินยืม', 'type' => 'fixed', 'default' => false, 'codes' => ['loan'], 'group' => 'loan'],
        'guarantee' => ['label' => 'ประกันผลงาน', 'type' => 'guarantee', 'default' => true, 'codes' => ['work_insurance'], 'group' => 'loan'],
        'other' => ['label' => 'อื่นๆ', 'type' => 'monthly', 'default' => false, 'codes' => ['other'], 'group' => 'other'],
    ];

    /** ช่องรายหักบนสลิปและทะเบียนเงินเดือน เรียงตามแผ่นเงินเดือนของบริษัท */
    public const GROUPS = [
        'tax' => 'ภงด.1/3',
        'sso' => 'ประกันสังคม',
        'welfare' => 'กองทุนสงเคราะห์ลูกจ้าง',
        'electric' => 'ค่าไฟ',
        'material' => 'คืนค่าวัสดุ/ค่าบัตร',
        'slf' => 'กยศ.',
        'absence' => 'ขาด-ลา-มาสาย',
        'loan' => 'คืนเงินยืม/ประกัน',
        'other' => 'อื่นๆ',
    ];

    /** ช่องที่รวมหลายบรรทัดเป็นบรรทัดเดียวบนสลิป (ใช้ชื่อช่อง ไม่ใช้ชื่อบรรทัด) */
    private const MERGED = ['absence', 'loan'];

    /** รายการที่มียอดสะสม/ยอดคงเหลือ */
    public const WITH_BALANCE = ['slf', 'loan', 'guarantee'];

    /** รายการที่คีย์ตัวเลขรายเดือน (ตาราง payroll_inputs) */
    public static function monthlyKinds(): array
    {
        return array_keys(array_filter(self::KINDS, fn (array $k) => in_array($k['type'], ['monthly', 'days'], true)));
    }

    /**
     * การตั้งค่ารายการหักของ 1 คน ครบทุกรายการ (ที่ยังไม่เคยตั้งใช้ค่าเริ่มต้น)
     *
     * @return array<string, array{enabled: bool, mode: ?string, amount: ?float, principal: ?float, opening_paid: float, note: ?string}>
     */
    public static function state(Employee $employee): array
    {
        $rows = $employee->deductions->keyBy('kind');

        return collect(self::KINDS)->map(function (array $kind, string $key) use ($rows) {
            /** @var EmployeeDeduction|null $row */
            $row = $rows->get($key);

            return [
                'enabled' => $row ? $row->enabled : $kind['default'],
                'mode' => $kind['type'] === 'tax' ? ($row?->mode ?: 'pnd3') : null,
                'amount' => $row?->amount === null ? null : (float) $row->amount,
                'principal' => $row?->principal === null ? null : (float) $row->principal,
                'opening_paid' => (float) ($row?->opening_paid ?? 0),
                'note' => $row?->note,
            ];
        })->all();
    }

    public static function groupOf(string $code): string
    {
        foreach (self::KINDS as $kind) {
            if (in_array($code, $kind['codes'], true)) {
                return $kind['group'];
            }
        }

        return 'other';
    }

    /**
     * ยอดรายหักของสลิป แยกตามช่อง
     *
     * @return array<string, float>
     */
    public static function byGroup(array $lines): array
    {
        $sum = array_fill_keys(array_keys(self::GROUPS), 0.0);
        foreach ($lines as $line) {
            if ($line['side'] === 'deduction') {
                $sum[self::groupOf($line['code'])] += (float) $line['amount'];
            }
        }

        return array_map(fn (float $v) => round($v, 2), $sum);
    }

    /**
     * บรรทัดรายหักที่แสดงบนสลิป เรียงตามช่อง — ช่องขาด-ลา-มาสาย และ คืนเงินยืม/ประกัน รวมเป็นบรรทัดเดียว
     *
     * @return list<array{name: string, note: ?string, amount: float}>
     */
    public static function display(array $lines): array
    {
        $byGroup = collect($lines)->where('side', 'deduction')->groupBy(fn (array $line) => self::groupOf($line['code']));
        $rows = [];
        foreach (self::GROUPS as $group => $label) {
            $items = $byGroup->get($group);
            if (! $items) {
                continue;
            }
            if (in_array($group, self::MERGED, true)) {
                $rows[] = [
                    'name' => $label,
                    'note' => $items->map(fn (array $l) => $l['name'].' '.number_format($l['amount'], 2).($l['note'] ? " ({$l['note']})" : ''))->implode(' · '),
                    'amount' => round($items->sum('amount'), 2),
                ];

                continue;
            }
            foreach ($items as $line) {
                $rows[] = ['name' => $line['name'], 'note' => $line['note'] ?? null, 'amount' => (float) $line['amount']];
            }
        }

        return $rows;
    }
}
