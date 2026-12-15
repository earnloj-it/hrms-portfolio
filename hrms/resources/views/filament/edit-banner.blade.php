{{-- แถบบอกว่ากำลังอยู่ในโซนแก้ไข (หน้า ?edit=1 และหน้าเพิ่ม/แก้ไขของทุกเมนู) — โซนดูข้อมูลไม่มีแถบนี้และไม่มีปุ่มแก้ --}}
@if (session('view_as'))
    <form class="pb-editing" role="status" method="post" action="{{ route('view-as') }}">
        @csrf
        กำลังดูในมุมมอง: {{ \Spatie\Permission\Models\Role::where('name', session('view_as'))->value('label') }} · ดูได้อย่างเดียว บันทึกไม่ได้
        <button type="submit" style="margin-left: .75rem; text-decoration: underline;">กลับเป็นผู้ดูแลระบบ (IT)</button>
    </form>
@endif
@if (\App\Filament\Support\EditMode::on())
    <div class="pb-editing" role="status">โหมดแก้ไขข้อมูล · สิ่งที่บันทึกในหน้านี้มีผลกับข้อมูลจริงทันที</div>
@endif
