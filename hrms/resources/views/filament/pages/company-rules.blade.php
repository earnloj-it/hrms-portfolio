<x-filament-panels::page>
    <p style="font-size:.85rem;opacity:.75;margin:0">
        ตัวเลขตั้งต้นมาจากระเบียบบริษัท (1 มี.ค. 2568) บันทึก HR.008.01-2569 / HR.009.01-2569 และขั้นตอน OT–เงินเดือน
        · จำนวนวันลาแก้ที่เมนู <strong>ประเภทการลา/โควตา</strong> · วันหยุดแก้ที่เมนู <strong>ปฏิทินลาและวันหยุด</strong> · กลุ่มเพดาน OT รายคนแก้ที่หน้าพนักงาน
    </p>

    <form wire:submit="save" style="display:grid;gap:1.5rem">
        {{ $this->form }}

        @if ($this->canManage())
            <div>
                <x-filament::button type="submit">บันทึกกฎบริษัท</x-filament::button>
            </div>
        @endif
    </form>
</x-filament-panels::page>
