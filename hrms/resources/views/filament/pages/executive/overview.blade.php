<x-filament-panels::page>
    @php
        $kpis = $this->kpis();
        $months = collect($this->months());
        [$from, $to] = $this->range();
        $tags = ['ok' => 'ปกติ', 'warn' => 'เฝ้าระวัง', 'bad' => 'เกินเกณฑ์', 'none' => 'ไม่มีข้อมูล', 'off' => 'ยังไม่เปิดใช้'];
        $flagged = collect($kpis)->whereIn('grade', ['bad', 'warn'])->sortBy(fn ($k) => $k['grade'] === 'bad' ? 0 : 1);
        $span = $from->eq($to) ? \App\Support\ThaiDate::day($to) : \App\Support\ThaiDate::day($from, false).' – '.\App\Support\ThaiDate::day($to);
        $series = fn (string $key) => $months->mapWithKeys(fn ($m) => [$m['label'] => $m[$key]])->all();
    @endphp
    <div class="pb-team pb-exec">
        <div class="pb-exec-filter">
            <x-filament::tabs label="ช่วงเวลา">
                @foreach (static::PERIODS as $key => $label)
                    <x-filament::tabs.item tag="a" :href="static::getUrl(array_filter(['period' => $key, 'department' => $this->department, 'type' => $this->type]))" :active="$key === $this->period">{{ $label }}</x-filament::tabs.item>
                @endforeach
            </x-filament::tabs>
            <select wire:model.live="department" aria-label="หน่วยงาน">
                <option value="">ทุกหน่วยงาน</option>
                @foreach ($this->departments() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
            <select wire:model.live="type" aria-label="ประเภทการจ้าง">
                <option value="">ทุกประเภทการจ้าง</option>
                @foreach ($this->types() as $key => $name)<option value="{{ $key }}">{{ $name }}</option>@endforeach
            </select>
            <span class="pb-day-asof">ข้อมูล {{ $span }} · เฉพาะพนักงานที่ต้องสแกนนิ้ว</span>
        </div>

        <section class="pb-panel">
            <h3 class="pb-hr-sub">สรุปประเด็นสำคัญ</h3>
            @forelse ($flagged as $k)
                <div class="pb-day-row"><div><em class="pb-tag is-{{ $k['grade'] }}">{{ $tags[$k['grade']] }}</em> {{ $k['label'] }} <b>{{ $k['value'] }}</b> <small>{{ $k['note'] }}</small></div></div>
            @empty
                <p class="pb-day-none">ตัวชี้วัดทุกตัวที่มีข้อมูลอยู่ในเกณฑ์</p>
            @endforelse
        </section>

        <div class="pb-stats">
            @foreach ($kpis as $k)
                <div class="pb-stat is-{{ $k['grade'] }}">
                    <span>{{ $k['label'] }} <em class="pb-tag is-{{ $k['grade'] }}">{{ $tags[$k['grade']] }}</em></span>
                    <b>{{ $k['value'] }}</b>
                    <small>{{ $k['note'] }}</small>
                </div>
            @endforeach
        </div>

        <div class="pb-hr-cols">
            <section class="pb-panel">
                <h3 class="pb-hr-sub">ขาดงานไม่วางแผน 12 เดือน (%) <small>เส้นประ = เกณฑ์เหลือง 3% และแดง 5%</small></h3>
                @include('filament.pages.executive.bars', ['values' => $series('unplanned'), 'lines' => [3 => 'warn', 5 => 'bad'], 'unit' => '%', 'label' => 'ขาดงานไม่วางแผน'])
            </section>
            <section class="pb-panel">
                <h3 class="pb-hr-sub">อัตรามาสายตามจริงรายเดือน (%) <small>ครั้งที่สาย ÷ วันมาทำงาน</small></h3>
                @include('filament.pages.executive.bars', ['values' => $series('late'), 'unit' => '%', 'label' => 'อัตรามาสาย'])
            </section>
            <section class="pb-panel">
                <h3 class="pb-hr-sub">อัตราลาออกสะสม 12 เดือน (%) <small>ผู้พ้นสภาพ ÷ พนักงานเฉลี่ย · เส้นประ = 15%</small></h3>
                @include('filament.pages.executive.bars', ['values' => $series('turnover'), 'lines' => [15 => 'warn'], 'unit' => '%', 'label' => 'อัตราลาออก'])
            </section>
            <section class="pb-panel">
                <h3 class="pb-hr-sub">ชั่วโมง OT รายเดือน <small>เดือนล่าสุดนับถึงวันนี้</small></h3>
                @include('filament.pages.executive.bars', ['values' => $series('ot'), 'unit' => ' ชม.', 'label' => 'ชั่วโมง OT'])
            </section>
        </div>
    </div>
</x-filament-panels::page>
