<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * ข้อมูลที่พนักงานกรอกเองใน LINE ทีละหมวด แล้ว HR ตรวจกับหลักฐาน
 *   profile = แบบฟอร์มประวัติพนักงาน (ข้อกำหนด 3.7) — หมวดข้อมูลส่วนตัว/ติดต่อที่ตรวจแล้วเขียนกลับทะเบียนพนักงาน
 *   tax     = ข้อมูลลดหย่อนภาษีรายปี (ข้อกำหนด 17, M14) — ยืนยันใหม่ทุกปี ปีก่อนเป็นค่าตั้งต้น
 * data = รายการแถว [[field => value], ...] (หมวดที่ไม่มี rows มี 1 แถว) เข้ารหัสทั้งก้อน (เลขบัตรคนในครอบครัว ข้อ 17.4)
 */
class EmployeeForm extends Model
{
    use LogsActivity;

    public const STATUSES = ['draft' => 'ร่าง', 'submitted' => 'รอ HR ตรวจ', 'returned' => 'HR ส่งกลับให้แก้', 'verified' => 'ตรวจแล้ว'];

    /** ความสัมพันธ์ในหมวดครอบครัว — key = รหัสผู้เกี่ยวข้องของใบลา (leave_relatives.code) ให้ใบลากิจดึงชื่อจริงได้ */
    public const FAMILY_RELATIONS = ['P02' => 'บิดา', 'P03' => 'มารดา', 'P04' => 'คู่สมรส', 'P05' => 'บุตร', 'P06' => 'พี่น้อง'];

    // หมวด => label, fields (ชื่อลงท้าย date = วันที่, amount = จำนวนเงิน, [label, ตัวเลือก] = เลือก), rows = จำนวนแถวให้กรอก, evidence = หลักฐานที่แนบ
    // optional = ไม่มีข้อมูลก็ถือว่ากรอกครบ (ไม่เตือน N57)
    public const FORMS = [
        'profile' => [
            'personal' => ['label' => 'ข้อมูลส่วนตัว', 'evidence' => 'บัตรประจำตัวประชาชนหรือหนังสือเดินทาง', 'fields' => [
                'prefix' => 'คำนำหน้า', 'first_name' => 'ชื่อ', 'last_name' => 'นามสกุล', 'name_en' => 'ชื่อ-นามสกุลภาษาอังกฤษ', 'nickname' => 'ชื่อเล่น',
                'birth_date' => 'วันเกิด', 'gender' => ['เพศ', ['male' => 'ชาย', 'female' => 'หญิง']], 'nationality' => 'สัญชาติ', 'marital_status' => 'สถานภาพสมรส', 'national_id' => 'เลขประจำตัวประชาชนหรือเลขหนังสือเดินทาง',
            ]],
            'address' => ['label' => 'ที่อยู่และการติดต่อ', 'evidence' => 'สำเนาทะเบียนบ้าน', 'fields' => [
                'registered_address' => 'ที่อยู่ตามทะเบียนบ้าน', 'current_address' => 'ที่อยู่ปัจจุบัน', 'phone' => 'โทรศัพท์', 'email' => 'อีเมล',
            ]],
            'emergency' => ['label' => 'ผู้ติดต่อกรณีฉุกเฉิน (อย่างน้อย 1 คน)', 'rows' => 2, 'fields' => ['name' => 'ชื่อ-นามสกุล', 'relation' => 'ความสัมพันธ์', 'phone' => 'โทรศัพท์']],
            'family' => ['label' => 'ครอบครัว', 'hint' => 'บิดา มารดา คู่สมรส บุตรทุกคน พี่น้อง', 'rows' => 10, 'evidence' => 'สูติบัตรบุตร / ทะเบียนสมรส', 'fields' => [
                'name' => 'ชื่อ-นามสกุล', 'relation' => ['ความสัมพันธ์', self::FAMILY_RELATIONS], 'birth_date' => 'วันเกิด', 'alive' => ['สถานะ', ['alive' => 'มีชีวิต', 'dead' => 'เสียชีวิต']], 'death_date' => 'วันที่เสียชีวิต',
            ]],
            'education' => ['label' => 'การศึกษา', 'evidence' => 'วุฒิบัตรหรือใบรับรองผลการศึกษา', 'fields' => ['degree' => 'วุฒิสูงสุด', 'institution' => 'สถาบัน', 'major' => 'สาขา', 'year' => 'ปีที่สำเร็จการศึกษา']],
            'work' => ['label' => 'ประวัติการทำงานก่อนเข้าบริษัท', 'optional' => true, 'rows' => 3, 'fields' => ['company' => 'บริษัท', 'position' => 'ตำแหน่ง', 'period' => 'ช่วงเวลา']],
            'license' => ['label' => 'ใบอนุญาตตามตำแหน่ง', 'optional' => true, 'rows' => 3, 'evidence' => 'สำเนาใบอนุญาต', 'fields' => [
                'kind' => 'ประเภท (ใบขับขี่ / กว. / ผู้บังคับปั้นจั่น / จป. / ใบอนุญาตทำงาน)', 'number' => 'เลขที่', 'expire_date' => 'วันหมดอายุ',
            ]],
            'bank' => ['label' => 'บัญชีรับเงินเดือน', 'evidence' => 'หน้าสมุดบัญชี', 'fields' => ['bank' => 'ธนาคาร', 'account_no' => 'เลขบัญชี', 'account_name' => 'ชื่อบัญชี']],
            'ppe' => ['label' => 'อุปกรณ์ป้องกันอันตราย', 'fields' => ['shirt_size' => 'ขนาดเสื้อ', 'shoe_size' => 'ขนาดรองเท้านิรภัย']],
        ],
        'tax' => [
            'personal' => ['label' => 'ส่วนตัวและเงินสมทบประกันสังคม', 'fields' => [], 'note' => 'ระบบใส่ให้ทุกคน ประกันสังคมดึงจากงวดเงินเดือน'],
            'spouse' => ['label' => 'คู่สมรสที่ไม่มีเงินได้', 'evidence' => 'ทะเบียนสมรส', 'fields' => ['name' => 'ชื่อ-นามสกุล', 'national_id' => 'เลขประจำตัวประชาชน', 'marriage_date' => 'วันจดทะเบียนสมรส']],
            'child' => ['label' => 'บุตร', 'rows' => 4, 'evidence' => 'สูติบัตรหรือทะเบียนบ้าน', 'fields' => [
                'name' => 'ชื่อ-นามสกุล', 'national_id' => 'เลขประจำตัวประชาชน', 'birth_year' => 'ปีเกิด (พ.ศ.)', 'order' => 'บุตรคนที่', 'studying' => 'สถานะการศึกษา',
            ]],
            'prenatal' => ['label' => 'ฝากครรภ์และคลอดบุตร', 'evidence' => 'ใบเสร็จรับเงินสถานพยาบาล', 'fields' => ['amount' => 'จำนวนเงิน (บาท)', 'paid_date' => 'วันที่']],
            'parent' => ['label' => 'อุปการะเลี้ยงดูบิดามารดา', 'rows' => 4, 'evidence' => 'หนังสือรับรองการหักลดหย่อน (ล.ย.03)', 'fields' => [
                'name' => 'ชื่อ-นามสกุล', 'national_id' => 'เลขประจำตัวประชาชน', 'birth_date' => 'วันเกิด',
            ]],
            'disabled' => ['label' => 'อุปการะผู้พิการหรือทุพพลภาพ', 'rows' => 2, 'evidence' => 'บัตรประจำตัวคนพิการ หรือ ล.ย.04', 'fields' => [
                'name' => 'ชื่อ-นามสกุล', 'national_id' => 'เลขประจำตัวประชาชน', 'relation' => 'ความสัมพันธ์',
            ]],
            'life_ins' => ['label' => 'เบี้ยประกันชีวิต', 'evidence' => 'หนังสือรับรองการชำระเบี้ย', 'fields' => ['insurer' => 'บริษัทประกัน', 'policy_no' => 'เลขกรมธรรม์', 'amount' => 'เบี้ยต่อปี (บาท)']],
            'health_ins' => ['label' => 'เบี้ยประกันสุขภาพตนเอง', 'evidence' => 'หนังสือรับรองการชำระเบี้ย', 'fields' => ['insurer' => 'บริษัทประกัน', 'policy_no' => 'เลขกรมธรรม์', 'amount' => 'เบี้ยต่อปี (บาท)']],
            'parent_health_ins' => ['label' => 'เบี้ยประกันสุขภาพบิดามารดา', 'evidence' => 'หนังสือรับรองการชำระเบี้ย', 'fields' => ['insurer' => 'บริษัทประกัน', 'policy_no' => 'เลขกรมธรรม์', 'amount' => 'เบี้ยต่อปี (บาท)']],
            'pension_ins' => ['label' => 'เบี้ยประกันชีวิตแบบบำนาญ', 'evidence' => 'หนังสือรับรองการชำระเบี้ย', 'fields' => ['insurer' => 'บริษัทประกัน', 'policy_no' => 'เลขกรมธรรม์', 'amount' => 'เบี้ยต่อปี (บาท)']],
            'rmf' => ['label' => 'กองทุน RMF', 'evidence' => 'หนังสือรับรองการซื้อหน่วยลงทุน', 'fields' => ['fund_company' => 'บริษัทจัดการ', 'amount' => 'จำนวนเงิน (บาท)']],
            'ssf' => ['label' => 'กองทุน SSF', 'evidence' => 'หนังสือรับรองการซื้อหน่วยลงทุน', 'fields' => ['fund_company' => 'บริษัทจัดการ', 'amount' => 'จำนวนเงิน (บาท)']],
            'thai_esg' => ['label' => 'กองทุน Thai ESG', 'evidence' => 'หนังสือรับรองการซื้อหน่วยลงทุน', 'fields' => ['fund_company' => 'บริษัทจัดการ', 'amount' => 'จำนวนเงิน (บาท)']],
            'home_loan' => ['label' => 'ดอกเบี้ยเงินกู้ซื้อที่อยู่อาศัย', 'evidence' => 'หนังสือรับรองดอกเบี้ย', 'fields' => ['lender' => 'ผู้ให้กู้', 'contract_no' => 'เลขสัญญา', 'amount' => 'ดอกเบี้ยต่อปี (บาท)']],
            'donation' => ['label' => 'เงินบริจาค', 'rows' => 3, 'evidence' => 'ข้อมูลในระบบ e-Donation', 'fields' => ['recipient' => 'ผู้รับบริจาค', 'amount' => 'จำนวนเงิน (บาท)', 'donate_date' => 'วันที่']],
        ],
    ];

    public const FORM_LABELS = ['profile' => 'แบบฟอร์มประวัติ', 'tax' => 'ลดหย่อนภาษี'];

    // หมวดประวัติที่ตรวจแล้วเขียนกลับทะเบียนพนักงาน (ข้อมูลหลัก)
    private const EMPLOYEE_COLUMNS = ['prefix', 'first_name', 'last_name', 'name_en', 'nickname', 'birth_date', 'gender', 'national_id', 'phone', 'email'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['data' => 'encrypted:array', 'verified_data' => 'encrypted:array', 'history' => 'encrypted:array', 'submitted_at' => 'datetime', 'verified_at' => 'datetime', 'confirmed_at' => 'datetime'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['employee_id', 'form', 'year', 'section', 'status'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function definition(): array
    {
        return self::FORMS[$this->form][$this->section];
    }

    /**
     * ชื่อคนในครอบครัวจากแบบฟอร์มประวัติ แยกตามรหัสผู้เกี่ยวข้อง เช่น ['P02' => ['นายสมชาย ใจดี']] — ใบลากิจใช้เลือกชื่อ
     * ใช้ข้อมูลที่พนักงานบันทึกไว้ (ยังไม่ต้องรอ HR ตรวจ) · ค่าเก่าที่พิมพ์ชื่อความสัมพันธ์เองก็นับถ้าตรงชื่อ
     *
     * @return array<string, list<string>>
     */
    public static function familyNames(Employee $employee): array
    {
        $rows = self::where(['employee_id' => $employee->id, 'form' => 'profile', 'year' => 0, 'section' => 'family'])->value('data') ?? [];
        $out = [];
        foreach ($rows as $row) {
            $code = isset(self::FAMILY_RELATIONS[$row['relation'] ?? '']) ? $row['relation'] : array_search(trim($row['relation'] ?? ''), self::FAMILY_RELATIONS, true);
            if ($code && trim($row['name'] ?? '') !== '') {
                $out[$code][] = trim($row['name']);
            }
        }

        return $out;
    }

    public function verify(User $user): void
    {
        // เปลี่ยนคู่สมรส: เก็บคนเดิมไว้ในประวัติ (ข้อ 3.7)
        $history = $this->history ?? [];
        $old = $this->spouse($this->verified_data);
        if ($old && ($this->spouse($this->data)['name'] ?? null) !== ($old['name'] ?? null)) {
            $history[] = $old + ['until' => today()->toDateString()];
        }
        $this->update(['status' => 'verified', 'note' => null, 'verified_by' => $user->id, 'verified_at' => now(), 'verified_data' => $this->data, 'history' => $history ?: null]);
        if ($this->form === 'profile' && in_array($this->section, ['personal', 'address'], true)) {
            $this->employee->update(array_filter(array_intersect_key($this->data[0] ?? [], array_flip(self::EMPLOYEE_COLUMNS)), fn ($v) => $v !== null && $v !== ''));
        }
    }

    private function spouse(?array $rows): ?array
    {
        return $this->form === 'profile' && $this->section === 'family'
            ? collect($rows)->first(fn (array $row) => in_array($row['relation'] ?? '', ['P04', self::FAMILY_RELATIONS['P04']], true))
            : null;
    }
}
