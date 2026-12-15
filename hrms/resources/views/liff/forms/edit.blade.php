@extends('liff.layout')
@section('title', $def['label'])
@section('back', route("liff.{$form}"))
@section('backLabel', $form === 'tax' ? 'ลดหย่อนภาษี' : 'แบบฟอร์มประวัติ')
@section('content')
    <form method="post" action="{{ route("liff.{$form}.edit", $section) }}" enctype="multipart/form-data">
        @csrf
        @if ($family->isNotEmpty())
            <datalist id="family">@foreach ($family as $name)<option value="{{ $name }}">@endforeach</datalist>
        @endif
        @if ($row?->verified_data)<p class="note warn">หมวดนี้ฝ่ายบุคคลตรวจแล้ว การแก้ไขเป็นคำขอแก้ไข มีผลเมื่อฝ่ายบุคคลอนุมัติ</p>@endif
        @isset($def['hint'])<p class="muted" style="margin:0 4px">{{ $def['hint'] }}</p>@endisset
        {{-- หลายแถว: แสดงแถวที่กรอกแล้ว + แถวว่าง 1 แถว ที่เหลือกด "เพิ่ม" ทีละแถว --}}
        @php $filled = collect(old('data', $data ?? []))->filter(fn ($r) => array_filter((array) $r))->keys()->max() ?? -1; @endphp
        @for ($i = 0; $i < ($def['rows'] ?? 1); $i++)
            <section data-row @if ($i > $filled + 1) hidden @endif>
                @if (($def['rows'] ?? 1) > 1)<h2>คนที่ / รายการที่ {{ $i + 1 }}</h2>@endif
                @foreach ($def['fields'] as $name => $field)
                    @php
                        [$label, $options] = is_array($field) ? $field : [$field, null];
                        $value = old("data.{$i}.{$name}", $data[$i][$name] ?? '');
                        $id = "f{$i}{$name}";
                    @endphp
                    <label for="{{ $id }}">{{ $label }}</label>
                    @if ($options)
                        <select id="{{ $id }}" name="data[{{ $i }}][{{ $name }}]">
                            <option value="">—</option>
                            @foreach ($options as $k => $text)<option value="{{ $k }}" @selected($value === $k)>{{ $text }}</option>@endforeach
                        </select>
                    @else
                        <input id="{{ $id }}" name="data[{{ $i }}][{{ $name }}]" value="{{ $value }}" maxlength="255"
                            type="{{ str_ends_with($name, 'date') ? 'date' : 'text' }}" @if ($name === 'amount') inputmode="decimal" @endif
                            @if ($name === 'name' && $family->isNotEmpty()) list="family" @endif>
                    @endif
                @endforeach
            </section>
        @endfor
        @if (($def['rows'] ?? 1) > $filled + 2)
            <button type="button" class="ghost" id="more" style="margin-top:0">+ เพิ่มคน / รายการ</button>
        @endif
        <script>
            (() => {
                const more = document.getElementById('more');
                more?.addEventListener('click', () => {
                    const rows = document.querySelectorAll('[data-row][hidden]');
                    rows[0].hidden = false;
                    rows[0].querySelector('input, select')?.focus();
                    if (rows.length === 1) more.remove();
                });
                // วันที่เสียชีวิตถามเฉพาะเมื่อเลือกสถานะ "เสียชีวิต"
                document.querySelectorAll('select[name$="[alive]"]').forEach((alive) => {
                    const date = document.getElementById(alive.id.replace('alive', 'death_date'));
                    const sync = () => { if (date) date.hidden = date.labels[0].hidden = alive.value !== 'dead'; };
                    alive.addEventListener('change', sync);
                    sync();
                });
            })();
        </script>
        <section>
            @isset($def['evidence'])
                <label for="attachment">หลักฐาน: {{ $def['evidence'] }} <span class="muted">(รูปหรือ PDF)</span></label>
                <input id="attachment" type="file" name="attachment" accept="image/*,application/pdf">
                @if ($row?->attachment_path)<p class="muted">แนบไว้แล้ว — แนบใหม่เพื่อแทนที่</p>@endif
            @endisset
            @if ($row?->status === 'returned' && $row->note)<p class="note warn">ฝ่ายบุคคลส่งกลับ: {{ $row->note }}</p>@endif
            @if ($form === 'profile')
                <button name="submit" value="1">ส่งให้ฝ่ายบุคคลตรวจ</button>
                <button name="submit" value="0" class="ghost">บันทึกไว้กรอกต่อ</button>
            @else
                <button>บันทึก</button>
            @endif
        </section>
    </form>
@endsection
