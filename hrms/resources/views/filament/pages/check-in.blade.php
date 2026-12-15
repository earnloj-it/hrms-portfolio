<x-filament-panels::page>
    @php
        $device = $this->device();
        $locations = $this->locations();
        $punches = $this->todayPunches();
        $bar = $this->todayBar();
        // ปุ่มหลักตามบริบท: ยังไม่มีการลงเวลา = เข้างาน, มีแล้ว = ออกงาน (อีกปุ่มเป็นปุ่มรอง)
        $primary = $punches->isEmpty() ? 'in' : 'out';
        $labels = ['in' => 'ลงเวลาเข้างาน', 'out' => 'ลงเวลาออกงาน'];
        $mascot = file_exists(public_path('images/pb-mascot.png')) ? asset('images/pb-mascot.png') : null;
    @endphp

    <div
        class="pb-ci"
        x-data="{
            busy: false, message: '', clock: '',
            init() { const tick = () => this.clock = new Date().toLocaleTimeString('th-TH', { hour12: false, hour: '2-digit', minute: '2-digit' }); tick(); setInterval(tick, 1000); },
            go(direction) {
                if (this.busy) return;
                if (!navigator.geolocation) { this.message = 'เบราว์เซอร์นี้ไม่รองรับ GPS — ลองเปิดด้วย Chrome หรือ Safari'; return; }
                this.busy = true; this.message = 'กำลังอ่านตำแหน่ง GPS…';
                navigator.geolocation.getCurrentPosition(
                    (p) => {
                        this.message = 'กำลังบันทึก…';
                        $wire.submit(direction, p.coords.latitude, p.coords.longitude, p.coords.accuracy)
                            .finally(() => { this.busy = false; this.message = ''; });
                    },
                    (e) => {
                        this.busy = false;
                        this.message = e.code === 1 ? 'ยังไม่ได้อนุญาตให้ใช้ตำแหน่ง — เปิดสิทธิ์ Location ให้เว็บนี้ในตั้งค่าเบราว์เซอร์ แล้วกดใหม่'
                            : 'อ่านตำแหน่งไม่ได้ — เปิด GPS แล้วออกไปที่โล่ง กดใหม่อีกครั้ง';
                    },
                    { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 }
                );
            }
        }"
    >
        @if ($device && $device->status !== 'approved')
            <div class="pb-ci-alert" role="alert">
                {{ $device->status === 'pending' ? 'เครื่องนี้ยังไม่ได้รับอนุมัติ — แจ้ง HR ให้อนุมัติการเปลี่ยนเครื่องก่อน จึงจะลงเวลาได้' : 'เครื่องนี้ถูกยกเลิกสิทธิ์ลงเวลา — ติดต่อ HR' }}
            </div>
        @endif

        <div>
            <div class="pb-ci-clock" x-text="clock" aria-live="off">{{ now()->format('H:i') }}</div>
            <div class="pb-ci-date">{{ now()->locale('th')->isoFormat('dddd D MMMM') }} {{ now()->year + 543 }} · เวลาที่บันทึกใช้เวลาของระบบ</div>
            @if ($locations->isEmpty())
                <div class="pb-ci-where is-warn">ยังไม่มีจุดลงเวลาสำหรับคุณ — ติดต่อ HR</div>
            @else
                <div class="pb-ci-where is-ok">ลงเวลาได้ที่: {{ $locations->pluck('name')->take(3)->implode(' · ') }}{{ $locations->count() > 3 ? ' และอีก '.($locations->count() - 3).' จุด' : '' }}</div>
            @endif
        </div>

        <div class="pb-ci-panel">
            <h4>เวลาของฉันวันนี้</h4>
            <x-time-bar :bar="$bar" tall />
            <div class="pb-ci-ticks" aria-hidden="true"><span>06</span><span>08</span><span>10</span><span>12</span><span>14</span><span>16</span><span>18</span></div>
            <div class="pb-ci-punches">
                @forelse ($punches as $punch)
                    <span><b>{{ $punch->punched_at->format('H:i') }}</b> {{ $punch->source === 'gps' ? ($punch->checkinLocation?->name ?? 'GPS') : ($punch->source === 'manual' ? 'ปรับเวลา' : 'เครื่องสแกน') }}</span>
                @empty
                    <span style="color:var(--pb-ink-2)">ยังไม่มีการลงเวลา — แท่งจะเริ่มยาวเมื่อคุณลงเวลาเข้า</span>
                @endforelse
            </div>
        </div>

        <div class="pb-ci-panel">
            <div class="pb-ci-selfie">
                <div class="pb-ci-selfie-thumb" @if ($selfie && ! $errors->has('selfie')) style="background-image:url('{{ $selfie->temporaryUrl() }}')" @endif>
                    @unless ($selfie && ! $errors->has('selfie')) รูป @endunless
                </div>
                <div>
                    <label>
                        <input type="file" accept="image/*" capture="user" wire:model="selfie">
                        {{ $selfie ? 'ถ่ายใหม่' : 'ถ่ายรูปตัวเอง' }}
                    </label>
                    <div wire:loading wire:target="selfie" style="color:var(--pb-ink-2);margin-top:.4rem">กำลังอัปโหลดรูป…</div>
                    @error('selfie') <div style="color:var(--pb-bad);margin-top:.4rem;font-weight:600">{{ $message }}</div> @enderror
                </div>
            </div>
        </div>

        <div class="pb-ci-actions">
            <button type="button" class="pb-ci-btn" x-on:click="go('{{ $primary }}')" x-bind:disabled="busy">{{ $labels[$primary] }}</button>
            <button type="button" class="pb-ci-btn is-secondary" x-on:click="go('{{ $primary === 'in' ? 'out' : 'in' }}')" x-bind:disabled="busy">{{ $labels[$primary === 'in' ? 'out' : 'in'] }}</button>
            <div class="pb-ci-msg" x-text="message" role="status" aria-live="polite"></div>
        </div>

        @if ($mascot && $punches->isEmpty())
            <div class="pb-ci-hello">
                <img src="{{ $mascot }}" alt="">
                <span>สวัสดีครับ! ถ่ายรูป แล้วกด "ลงเวลาเข้างาน" ได้เลย — ต้องอยู่ในพื้นที่หน้างานและเปิด GPS</span>
            </div>
        @endif

        <div style="font-size:.8rem;color:var(--pb-ink-3)">อุปกรณ์: {{ $device?->label ?? '—' }}</div>
    </div>
</x-filament-panels::page>
