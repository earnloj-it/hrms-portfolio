@use('App\Filament\Resources\Employees\Pages\ListEmployees')
@use('App\Models\DepartmentMove')
<section class="pb-panel pb-moves">
    <h3>ประวัติการย้ายหน่วยงาน</h3>
    @if ($moves->isEmpty())
        <p>ยังไม่มีการย้ายหน่วยงานตั้งแต่เริ่มเก็บประวัติ (3 ธ.ค. 2569) — ระบบจะบันทึกเองทุกครั้งที่หน่วยงานของคนนี้เปลี่ยน</p>
    @else
        <p>ระบบบันทึกเองทุกครั้งที่หน่วยงานเปลี่ยน ทั้งที่ย้ายในระบบนี้และที่ย้ายตาม LegacyHR</p>
        <ol>
            @foreach ($moves as $move)
                <li>
                    <time datetime="{{ $move->effective_date->toDateString() }}">{{ ListEmployees::date($move->effective_date) }}</time>
                    <span>{{ $move->from?->short_name ?? 'ยังไม่ระบุหน่วยงาน' }} ไป <b>{{ $move->to?->short_name ?? 'ยังไม่ระบุหน่วยงาน' }}</b></span>
                    <small>{{ implode(' · ', array_filter([DepartmentMove::SOURCES[$move->source] ?? $move->source, $move->author?->name ? 'โดย '.$move->author->name : null, $move->note])) }}</small>
                </li>
            @endforeach
        </ol>
    @endif
</section>
