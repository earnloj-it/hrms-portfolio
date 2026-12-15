<?php

namespace App\Support;

use App\Models\HrSetting;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * ตัวเลขของกฎบริษัท = ค่าเริ่มต้นใน config('hr.rules') ทับด้วยค่าที่ HR แก้ในหน้า "กฎบริษัท" (ตาราง hr_settings)
 * แต่ละค่ามีวันที่มีผล (ข้อกำหนด 3.6): ค่าที่ใช้ ณ วันใด = แถวที่ effective_from ล่าสุดไม่เกินวันนั้น — ไม่ระบุวัน = วันนี้
 * ผูกเป็น singleton ใน container — ใช้ app(HrRules::class) หรือ HrRules::value('key')
 */
class HrRules
{
    /** effective_from ของค่าที่มีผลตั้งแต่ต้น */
    public const BEGINNING = '2000-01-01';

    private ?Collection $rows = null;

    private array $values = [];

    public static function value(string $key, ?CarbonInterface $on = null): mixed
    {
        return app(self::class)->get($key, $on);
    }

    public function get(string $key, ?CarbonInterface $on = null): mixed
    {
        return $this->all($on)[$key] ?? null;
    }

    public function all(?CarbonInterface $on = null): array
    {
        $on = ($on ?? today())->toDateString();
        // ก่อน migrate ครั้งแรกยังไม่มีตาราง → ใช้ค่าเริ่มต้น
        $this->rows ??= rescue(fn () => HrSetting::all()->sortBy('effective_from')->values(), collect(), false);

        return $this->values[$on] ??= array_merge(config('hr.rules'), array_intersect_key(
            $this->rows->where('effective_from', '<=', $on)->pluck('value', 'key')->all(), // แถวหลัง (วันที่ใหม่กว่า) ทับแถวก่อน
            config('hr.rules'),
        ));
    }

    /**
     * บันทึกเฉพาะคีย์ที่รู้จัก — $from (Y-m-d) = วันที่ค่าใหม่เริ่มมีผล ค่าก่อนวันนั้นคงเดิม; ไม่ระบุ = แก้ค่าที่ใช้อยู่วันนี้
     * เก็บเฉพาะแถวที่ทำให้ค่าเปลี่ยนจากวันก่อนหน้า (แถวแรกสุดเทียบกับค่าเริ่มต้น)
     */
    public function save(array $values, ?string $from = null): void
    {
        $this->all();
        foreach (array_intersect_key($values, config('hr.rules')) as $key => $value) {
            $default = config("hr.rules.{$key}");
            $value = match (true) {
                is_bool($default) => (bool) $value,
                is_float($default) => (float) $value,
                default => (float) $value == (int) $value ? (int) $value : (float) $value,
            };

            $at = ['key' => $key, 'effective_from' => $from
                ?? $this->rows->where('key', $key)->where('effective_from', '<=', today()->toDateString())->last()?->effective_from
                ?? self::BEGINNING];

            if ($value == $this->get($key, CarbonImmutable::parse($at['effective_from'])->subDay())) {
                HrSetting::where($at)->get()->each->delete();
            } else {
                HrSetting::updateOrCreate($at, ['value' => $value]);
            }
        }
        $this->rows = null;
        $this->values = [];
    }

    /**
     * รอบตัดยอดเวลาของ "งวดเดือน" — cutoff 25: งวด ก.ย. = 26 ส.ค. – 25 ก.ย. | cutoff 0: 1 – สิ้นเดือน
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function cycle(int $year, int $month): array
    {
        $first = CarbonImmutable::create($year, $month, 1);
        $cutoff = (int) $this->get('cutoff_day');

        if ($cutoff < 1 || $cutoff > 27) {
            return [$first, $first->endOfMonth()->startOfDay()];
        }

        return [$first->subMonth()->setDay($cutoff + 1), $first->setDay($cutoff)];
    }

    /** วันที่นี้อยู่ในงวดเดือนไหน @return array{0: int, 1: int} [ปี, เดือน] */
    public function cycleOf(CarbonInterface $date): array
    {
        $cutoff = (int) $this->get('cutoff_day');
        $month = CarbonImmutable::parse($date)->startOfMonth();
        if ($cutoff >= 1 && $cutoff <= 27 && $date->day > $cutoff) {
            $month = $month->addMonth();
        }

        return [$month->year, $month->month];
    }

    /** ค่าแรงต่อนาที = เงินเดือน ÷ 30 วัน ÷ 8 ชม. ÷ 60 */
    public function minuteRate(float $salary): float
    {
        return $salary / (int) $this->get('pay_days_per_month') / (int) $this->get('pay_hours_per_day') / 60;
    }
}
