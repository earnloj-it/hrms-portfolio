@extends('liff.layout')
@section('title', $preview ? 'ตรวจสอบใบลา' : 'ยื่นใบลา')
@section('back', route('liff.leave'))
@section('backLabel', 'ลางาน')
{{-- แบบ A "ฟอร์มเดียว" (ผู้ใช้เลือก 8 ธ.ค. 2569, docs/design/liff-leave): การ์ดใบเดียว ประเภทเป็น dropdown ช่วงเวลาเป็นแถบสลับ --}}
@push('head')<style>
    .why { margin-top: 12px; padding: 14px; border-radius: 14px; background: var(--hr-pale); }
    .why .muted { margin: 8px 0 0; color: var(--ink-2); }
    .dates small { display: block; margin-bottom: 4px; font-size: .78rem; color: var(--ink-3); }
    .seg { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 4px; padding: 4px; border-radius: 14px; background: var(--soft); }
    .seg label { position: relative; margin: 0; padding: 9px 0; border-radius: 10px; color: var(--ink-2); font-size: .86rem; font-weight: 400; text-align: center; cursor: pointer; transition: background .2s, color .2s; }
    .seg input { position: absolute; inset: 0; opacity: 0; cursor: pointer; }
    .seg label:has(:checked) { background: #fff; color: var(--hr-deep); font-weight: 600; box-shadow: 0 3px 8px -4px rgba(142, 15, 65, .55); }
    .seg label:has(:focus-visible) { outline: 2px solid var(--hr); outline-offset: 1px; }
    .seg label:has(:disabled) { color: #b5afb1; cursor: not-allowed; }
    dl { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 10px 16px; margin: 0; font-size: .95rem; }
    dt { color: var(--ink-3); } dd { margin: 0; font-weight: 500; text-align: right; font-variant-numeric: tabular-nums; }
    dl hr { grid-column: 1 / -1; width: 100%; margin: 2px 0; border: 0; border-top: 1px solid var(--line); }
    .edit { display: block; margin-top: 6px; padding: 12px; font-size: .92rem; font-weight: 500; text-align: center; }
</style>@endpush
@section('content')
    @if (! $preview)
        @php($hourly = $types->filter(fn ($row) => in_array($row['type']->code, config('hr.hourly_leave_codes'), true))->map(fn ($row) => $row['type']->id)->values())
        <form method="post" action="{{ route('liff.leave.check') }}" enctype="multipart/form-data">
            @csrf
            <section>
                <label for="type">ประเภทการลา</label>
                @if ($types->isEmpty())
                    <p class="muted">ยังไม่มีประเภทการลาที่คุณมีสิทธิในระบบ กรุณาติดต่อฝ่ายบุคคล</p>
                @else
                    <select id="type" name="leave_type_id" required>
                        <option value="">เลือกประเภทการลา</option>
                        @foreach ($types as $row)
                            @if ($row['type']->isOther() && ! ($other ?? false))
                                @php($other = true)
                                <optgroup label="ลาอื่นๆ">
                            @endif
                            <option value="{{ $row['type']->id }}" @if ($row['type']->requires_attachment) data-file @endif @if (! $row['type']->is_paid) data-unpaid @endif @selected(request('leave_type_id') == $row['type']->id)>{{ $row['type']->name }} · {{ $row['balance']['entitlement'] === null ? ($row['type']->is_paid ? 'ไม่จำกัดวัน' : 'ไม่ได้รับค่าจ้าง') : 'เหลือ '.$num($row['balance']['remaining']) }}</option>
                        @endforeach
                        @if ($other ?? false)</optgroup>@endif
                    </select>
                @endif
                <p class="note warn" id="unpaidNote" style="margin:12px 0 0" hidden>การลาไม่รับค่าจ้าง มีผลต่อการประเมินผลปลายปีและการพิจารณาโบนัส</p>
                {{-- ข้อกำหนด 3.5 / 6.2 ข้อ 2: ลากิจและลากิจฉุกเฉินเลือกเหตุผลจากรายการ — สคริปต์ท้ายฟอร์มเติมตัวเลือกตามประเภทที่เลือก --}}
                <div class="why" id="why" hidden>
                    <label for="reason">สาเหตุ</label>
                    <select id="reason" name="leave_reason_id"></select>
                    <label for="relative">ผู้เกี่ยวข้อง</label>
                    <select id="relative" name="leave_relative_id"></select>
                    {{-- ชื่อจริงจากประวัติครอบครัว (แบบฟอร์มประวัติ) — ขึ้นเมื่อผู้เกี่ยวข้องเป็นคนในครอบครัว --}}
                    <div id="personBox" hidden>
                        <label for="person">ชื่อ</label>
                        <select id="person" name="relative_person"></select>
                    </div>
                    <p class="muted" id="noFamily" hidden>ยังไม่มีชื่อ<span></span>ในประวัติครอบครัว — ยื่นได้ แล้วเพิ่มชื่อที่ ข้อมูลของฉัน › แบบฟอร์มประวัติ</p>
                    <p class="muted">เหตุที่ไม่อยู่ในรายการให้ใช้ลาพักร้อน</p>
                </div>

                <label for="start">วันที่ลา</label>
                <div class="two dates">
                    <div><small>ตั้งแต่</small><input id="start" type="date" name="start_date" value="{{ request('start_date') }}" required onchange="end.value = end.value < this.value ? this.value : end.value; end.min = this.value"></div>
                    <div><small>ถึง</small><input id="end" type="date" name="end_date" value="{{ request('end_date') }}" required aria-label="ถึงวันที่"></div>
                </div>

                <label id="partLabel">ช่วงเวลา</label>
                <div class="seg" role="radiogroup" aria-labelledby="partLabel">
                    @foreach ($dayParts as $value => $label)
                        <label><input type="radio" name="day_part" value="{{ $value }}" @checked(request('day_part', 'full') === $value)>{{ $label }}</label>
                    @endforeach
                </div>
                <div id="hoursBox">
                    <label for="hours">จำนวนชั่วโมง</label>
                    <select id="hours" name="hours">
                        @for ($h = 1; $h < $perDay; $h++)<option value="{{ $h }}" @selected(request('hours', 1) == $h)>{{ $h }} ชั่วโมง</option>@endfor
                    </select>
                </div>
                <p class="muted" style="margin-top:8px">ครึ่งวันและรายชั่วโมงลาได้ครั้งละวันเดียว</p>

                <label for="detail">เหตุผล / รายละเอียด <span class="muted">(ไม่บังคับ)</span></label>
                <textarea id="detail" name="reason" maxlength="1000" rows="2">{{ request('reason') }}</textarea>

                <label for="attachment">แนบไฟล์หลักฐาน <span class="muted" id="fileHint"></span></label>
                @if ($file = session('liff.leave_file'))<p class="muted" style="margin:0 0 6px">แนบไว้แล้ว: {{ $file['name'] }} — เลือกไฟล์ใหม่ถ้าต้องการเปลี่ยน</p>@endif
                <input id="attachment" type="file" name="attachment" accept="image/*,application/pdf">
            </section>
            <button>ตรวจสอบ</button>
        </form>
        <script>
            (() => {
                const lists = {{ Js::from($reasonLists) }}, family = {{ Js::from((object) $family) }}, hourly = {{ Js::from($hourly) }}, picked = {{ Js::from([request('leave_reason_id'), request('leave_relative_id'), request('relative_person')]) }};
                const $ = (id) => document.getElementById(id), type = $('type'), why = $('why'), reason = $('reason'), relative = $('relative'), person = $('person');
                // เติมตัวเลือกใหม่ทั้งชุด (iOS ไม่ซ่อน option ที่ใส่ hidden) · เหลือตัวเลือกเดียวเลือกให้เลย
                const fill = (select, rows, value, blank) => {
                    select.replaceChildren(new Option(blank, ''), ...rows.map((row) => new Option(row.name, row.id)));
                    select.value = rows.some((row) => row.id == value) ? value : rows.length === 1 ? rows[0].id : '';
                };
                const rows = () => lists[type?.value] ?? [];
                const names = () => {
                    const who = rows().find((row) => row.id == reason.value)?.relatives.find((r) => r.id == relative.value);
                    const list = (who && family[who.code]) || [];
                    fill(person, list.map((name) => ({ id: name, name })), picked[2], 'เลือกชื่อ');
                    $('personBox').hidden = ! list.length;
                    person.required = list.length > 0;
                    $('noFamily').hidden = ! who || who.code === 'P01' || list.length > 0;
                    $('noFamily').querySelector('span').textContent = who?.name ?? '';
                };
                const people = () => { fill(relative, rows().find((row) => row.id == reason.value)?.relatives ?? [], picked[1], 'เลือกผู้เกี่ยวข้อง'); names(); };
                const parts = () => {
                    const hour = document.querySelector('[name=day_part][value=hour]');
                    hour.disabled = !! type?.value && ! hourly.includes(+type.value);
                    if (hour.disabled && hour.checked) document.querySelector('[name=day_part][value=full]').checked = true;
                    $('hoursBox').hidden = ! hour.checked;
                };
                // ประเภท/สาเหตุที่บังคับแนบ (ลาป่วยมีใบรับรองแพทย์ ปฐมนิเทศ ฯลฯ): ต้องแนบตอนยื่น ไม่มีแนบภายหลัง
                const file = () => {
                    const must = type?.selectedOptions[0]?.hasAttribute('data-file') || !! rows().find((row) => row.id == reason.value)?.file;
                    $('attachment').required = must && ! {{ Js::from((bool) session('liff.leave_file')) }};
                    $('fileHint').textContent = must ? '(รูปหรือ PDF · ต้องแนบ)' : '(รูปหรือ PDF · ถ้ายังไม่มี แนบภายหลังได้)';
                };
                const causes = () => {
                    why.hidden = ! rows().length;
                    $('unpaidNote').hidden = ! type?.selectedOptions[0]?.hasAttribute('data-unpaid');
                    reason.required = relative.required = rows().length > 0;
                    fill(reason, rows(), picked[0], 'เลือกสาเหตุ');
                    people();
                    parts();
                    file();
                };
                type?.addEventListener('change', causes);
                reason.addEventListener('change', () => { people(); file(); });
                relative.addEventListener('change', names);
                document.querySelectorAll('[name=day_part]').forEach((radio) => radio.addEventListener('change', parts));
                causes();
            })();
        </script>
    @else
        <section>
            <dl>
                <dt>ประเภท</dt><dd>{{ $preview['type']->name }}</dd>
                @if ($preview['reason'])<dt>สาเหตุ</dt><dd>{{ $preview['reason']->name }}</dd>@endif
                @if ($preview['relative'])<dt>ผู้เกี่ยวข้อง</dt><dd>{{ $preview['relative']->name }}@if ($preview['person'])<br>{{ $preview['person'] }}@endif</dd>@endif
                <dt>วันที่</dt><dd>{{ $range($preview['start_date'], $preview['end_date']) }}</dd>
                <dt>ช่วงเวลา</dt><dd>{{ $dayParts[$preview['day_part']] }}@if ($preview['day_part'] === 'hour') · {{ $preview['hours'] }} ชม.@endif</dd>
                @if ($preview['detail'])<dt>เหตุผล</dt><dd>{{ $preview['detail'] }}</dd>@endif
                <dt>หลักฐาน</dt><dd class="{{ $preview['file'] ? 'is-ok' : '' }}">{{ $preview['file'] ? 'แนบแล้ว' : 'ยังไม่แนบ' }}</dd>
                <hr>
                <dt>ใช้สิทธิ <span class="muted">{{ $preview['type']->count_calendar_days ? '(รวมวันหยุด)' : '(วันทำงาน)' }}</span></dt><dd>{{ $num($preview['days']) }}</dd>
                @if ($preview['balance']['entitlement'] !== null)
                    <dt>คงเหลือก่อนลา</dt><dd>{{ $num($preview['balance']['remaining']) }}</dd>
                    <dt>คงเหลือหลังลา</dt><dd>{{ $num(max(0, $preview['balance']['remaining'] - $preview['days'])) }}</dd>
                @endif
                @if (! $preview['type']->is_paid)<dt>ค่าจ้าง</dt><dd class="is-warn">ไม่ได้รับค่าจ้าง</dd>@endif
                <dt>วันลารวมทั้งปี</dt>
                <dd class="{{ $preview['bonusDays'] >= $preview['bonusLimit'] ? 'is-warn' : '' }}">{{ $num($preview['bonusDays']) }} <span class="muted">/ เกณฑ์ {{ $num($preview['bonusLimit']) }}</span></dd>
            </dl>
        </section>

        @if (! $preview['type']->is_paid)<div class="note warn" role="note">การลาไม่รับค่าจ้าง มีผลต่อการประเมินผลปลายปีและการพิจารณาโบนัส</div>@endif
        @php($edit = route('liff.leave.new', request()->only('leave_type_id', 'day_part', 'hours', 'leave_reason_id', 'leave_relative_id', 'relative_person', 'reason')))
        @if ($preview['errors'])
            <div class="note bad" role="alert">ยื่นใบลานี้ไม่ได้<ul>@foreach ($preview['errors'] as $message)<li>{{ $message }}</li>@endforeach</ul></div>
            <a class="btn ghost" style="margin-top:0" href="{{ $edit }}">แก้ไข</a>
        @else
            <form method="post" action="{{ route('liff.leave.store') }}" enctype="multipart/form-data">
                @csrf
                @foreach (\App\Http\Controllers\Liff\LeaveController::QUERY as $field)<input type="hidden" name="{{ $field }}" value="{{ $field === 'reason' ? $preview['detail'] : ($preview[$field] ?? '') }}">@endforeach
                {{-- เหลือเฉพาะสิ่งที่หน้าแรกถามไม่ได้: ผู้ปฏิบัติงานแทน (ขึ้นกับประเภท) และไฟล์ ถ้าประเภทนี้บังคับแนบแต่ยังไม่แนบ --}}
                @if ($preview['team']->isNotEmpty())
                    <section>
                            <label for="substitute">ผู้ปฏิบัติงานแทน</label>
                            <select id="substitute" name="substitute_employee_id" required>
                                <option value="">เลือกจากทีม</option>
                                @foreach ($preview['team'] as $mate)<option value="{{ $mate->id }}" @selected(old('substitute_employee_id') == $mate->id)>{{ $mate->full_name }}@if ($mate->nickname) ({{ $mate->nickname }})@endif</option>@endforeach
                            </select>
                    </section>
                @endif
                @if ($preview['reason']?->evidence && ! $preview['reason']->requires_attachment && ! $preview['file'])<p class="muted">หลักฐานที่ต้องแนบภายหลัง: {{ $preview['reason']->evidence }}</p>@endif
                <button>ยืนยันส่งใบลา</button>
                <a class="edit" href="{{ $edit }}">แก้ไข</a>
            </form>
        @endif
    @endif
@endsection
