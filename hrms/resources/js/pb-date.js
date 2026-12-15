/*
 * ตัวเลือกวันที่ของ ACME-HRMS (ใช้ทุกหน้าที่มีตัวกรองวันที่ — ดู resources/views/components/date-nav.blade.php)
 * โหมด: day = 'YYYY-MM-DD' | month = 'YYYY-MM' | year = 'YYYY' | range = { from, until } ('YYYY-MM-DD' หรือ null)
 * วันที่เก็บเป็น ค.ศ. เสมอ แสดงเป็น พ.ศ.; คำนวณด้วย UTC ล้วนเพื่อไม่ให้เวลาเครื่องผู้ใช้ทำวันเลื่อน
 */
document.addEventListener('alpine:init', () => {
    const MONTHS = ['มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];
    const SHORT = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    const DAYS = ['อาทิตย์', 'จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์'];
    const pad = (n) => String(n).padStart(2, '0');
    const iso = (d) => `${d.getUTCFullYear()}-${pad(d.getUTCMonth() + 1)}-${pad(d.getUTCDate())}`;
    const date = (s) => new Date(`${s}T00:00:00Z`);
    const make = (y, m, d) => iso(new Date(Date.UTC(y, m, d)));
    const add = (s, n) => iso(new Date(date(s).getTime() + n * 86400000));
    const parts = (s) => s.split('-').map(Number);
    const dayText = (s, year = true) => { const [y, m, d] = parts(s); return `${d} ${SHORT[m - 1]}${year ? ` ${y + 543}` : ''}`; };

    window.Alpine.data('pbDate', (config) => ({
        mode: config.mode,
        value: config.value,
        today: config.today,
        max: config.max,
        current: config.current,
        cutoff: config.cutoff,
        panel: config.mode === 'range' ? 'day' : config.mode,
        y: 2026,
        m: 0,
        picking: null, // วันแรกที่เลือกค้างไว้ (โหมดช่วงวันที่)
        open: false,

        // ---------- ค่าปัจจุบัน ----------
        get range() {
            const v = this.value && typeof this.value === 'object' ? this.value : {};
            return { from: v.from ? String(v.from).slice(0, 10) : null, until: v.until ? String(v.until).slice(0, 10) : null };
        },
        get text() {
            if (this.mode === 'range') {
                const { from, until } = this.range;
                if (!from && !until) return 'ทุกวัน';
                if (from && !until) return `ตั้งแต่ ${dayText(from)}`;
                if (!from) return `ถึง ${dayText(until)}`;
                if (from === until) return dayText(from);
                if (from.slice(0, 7) === until.slice(0, 7)) return `${Number(from.slice(8))} – ${dayText(until)}`;
                return `${dayText(from, from.slice(0, 4) !== until.slice(0, 4))} – ${dayText(until)}`;
            }
            const v = this.value ? String(this.value) : '';
            if (!v) return 'ทั้งหมด';
            if (this.mode === 'year') return `ปี ${Number(v) + 543}`;
            if (this.mode === 'month') { const [y, m] = parts(v); return `${MONTHS[m - 1]} ${y + 543}`; }
            return `${DAYS[date(v).getUTCDay()]} ${dayText(v)}`;
        },
        get isCurrent() {
            return this.mode === 'range' ? true : String(this.value ?? '') === this.current;
        },

        // ---------- เลื่อนก่อน/ถัดไป ----------
        step(n) {
            const next = this.stepped(n);
            if (next) this.value = next;
        },
        stepped(n) {
            if (this.mode === 'range') return this.steppedRange(n);
            const base = this.value ? String(this.value) : this.current;
            let next;
            if (this.mode === 'year') next = String(Number(base) + n);
            else if (this.mode === 'month') { const [y, m] = parts(base); next = make(y, m - 1 + n, 1).slice(0, 7); }
            else next = add(base, n);
            return this.blocked(next) ? null : next;
        },
        // ช่วงวันที่: เต็มเดือน → เลื่อนทีละเดือน, เต็มรอบตัดยอด → ทีละรอบ, อื่น ๆ → เลื่อนเท่าความยาวช่วง
        steppedRange(n) {
            const { from, until } = this.range;
            if (!from) return null;
            const end = until ?? this.today;
            const [y, m, d] = parts(from);
            const monthEnd = make(y, m, 0);
            let next;
            if (d === 1 && (end === monthEnd || (!until && from.slice(0, 7) === this.today.slice(0, 7)))) next = { from: make(y, m - 1 + n, 1), until: make(y, m + n, 0) };
            else if (this.cutoff && d === this.cutoff + 1 && end === make(y, m, this.cutoff)) next = { from: make(y, m - 1 + n, this.cutoff + 1), until: make(y, m + n, this.cutoff) };
            else { const length = Math.round((date(end) - date(from)) / 86400000) + 1; next = { from: add(from, length * n), until: add(end, length * n) }; }
            return this.blocked(next.from) ? null : next;
        },
        blocked(v) {
            return Boolean(this.max && v > this.max.slice(0, v.length));
        },

        // ---------- เปิด/ปิด ----------
        toggle() {
            const pop = this.$refs.pop;
            if (pop.matches(':popover-open')) return pop.hidePopover();
            const base = this.mode === 'range' ? (this.range.until ?? this.range.from ?? this.today) : String(this.value || this.current);
            const [y, m] = parts(base);
            this.y = y;
            this.m = (m ?? 1) - 1;
            this.panel = this.mode === 'range' ? 'day' : this.mode;
            this.picking = null;
            pop.showPopover();
            this.place();
            this.$nextTick(() => {
                this.place();
                (pop.querySelector('[data-cell].is-selected:not(:disabled)') ?? pop.querySelector('[data-cell]:not(:disabled)'))?.focus({ preventScroll: true });
            });
        },
        close() {
            if (this.$refs.pop.matches(':popover-open')) this.$refs.pop.hidePopover();
        },
        place() {
            const pop = this.$refs.pop;
            if (window.innerWidth <= 640) { pop.style.top = ''; pop.style.left = ''; return; } // จอแคบ: แผ่นล่างจอ (CSS)
            const box = this.$refs.button.getBoundingClientRect();
            const left = Math.max(8, Math.min(box.left, window.innerWidth - pop.offsetWidth - 8));
            const below = box.bottom + 6;
            const top = below + pop.offsetHeight > window.innerHeight - 8 && box.top - pop.offsetHeight - 6 > 8 ? box.top - pop.offsetHeight - 6 : below;
            pop.style.left = `${left}px`;
            pop.style.top = `${top}px`;
        },

        // ---------- ตารางในแผง ----------
        get title() {
            if (this.panel === 'day') return `${MONTHS[this.m]} ${this.y + 543}`;
            if (this.panel === 'month') return `ปี ${this.y + 543}`;
            return `${this.yearFrom + 543} – ${this.yearFrom + 554}`;
        },
        // ชุดละ 12 ปี จบที่ปีล่าสุดที่เลือกได้ (ไม่มีเพดาน = ปีหน้า)
        get yearFrom() {
            const last = this.max ? Number(this.max.slice(0, 4)) : Number(this.today.slice(0, 4)) + 1;
            return last - 11 + Math.ceil((this.y - last) / 12) * 12;
        },
        page(n) {
            if (this.panel === 'day') { const d = new Date(Date.UTC(this.y, this.m + n, 1)); this.y = d.getUTCFullYear(); this.m = d.getUTCMonth(); }
            else this.y += this.panel === 'month' ? n : n * 12;
        },
        // กดหัวแผง: ปฏิทินวัน → เลือกเดือน → เลือกปี
        zoomOut() {
            if (this.panel === 'day') this.panel = 'month';
            else if (this.panel === 'month') this.panel = 'year';
        },
        get cells() {
            const selected = this.mode === 'range' ? null : String(this.value ?? '');
            if (this.panel === 'year') {
                return Array.from({ length: 12 }, (_, i) => this.yearFrom + i).map((y) => this.cell(String(y), String(y + 543), { on: this.mode === 'year' ? selected === String(y) : y === this.y, now: String(y) === this.today.slice(0, 4) }));
            }
            if (this.panel === 'month') {
                return SHORT.map((label, i) => { const v = `${this.y}-${pad(i + 1)}`; return this.cell(v, label, { on: this.mode === 'month' ? selected === v : i === this.m && this.mode !== 'month', now: v === (this.mode === 'month' ? this.current : this.today.slice(0, 7)) }); });
            }
            const first = make(this.y, this.m, 1);
            const start = add(first, -((date(first).getUTCDay() + 6) % 7));
            const { from, until } = this.picking ? { from: this.picking, until: this.picking } : this.range;
            return Array.from({ length: 42 }, (_, i) => add(start, i)).map((v) => this.cell(v, String(Number(v.slice(8))), {
                out: Number(v.slice(5, 7)) - 1 !== this.m,
                sun: date(v).getUTCDay() === 0,
                now: v === this.today,
                on: this.mode === 'range' ? v === from || v === until : selected === v,
                mid: this.mode === 'range' && from && until && v > from && v < until,
                aria: `${DAYS[date(v).getUTCDay()]} ${dayText(v)}`,
            }));
        },
        cell(v, label, state) {
            return { v, label, aria: state.aria ?? null, disabled: this.blocked(v), classes: { 'is-selected': state.on, 'is-now': state.now, 'is-out': state.out, 'is-sun': state.sun, 'is-mid': state.mid } };
        },
        pick(v) {
            if (this.panel === 'year' && this.mode !== 'year') { this.y = Number(v); this.panel = 'month'; return; }
            if (this.panel === 'month' && this.mode !== 'month') { this.m = Number(v.slice(5)) - 1; this.panel = 'day'; return; }
            if (this.mode === 'range') {
                if (!this.picking) { this.picking = v; return; }
                this.value = v < this.picking ? { from: v, until: this.picking } : { from: this.picking, until: v };
                this.picking = null;
            } else {
                this.value = v;
            }
            this.close();
        },
        set(v) {
            this.value = v;
            this.picking = null;
            this.close();
        },
        clear() { this.set(this.mode === 'range' ? { from: null, until: null } : ''); },
        goCurrent() { this.set(this.current); },

        // ---------- ช่วงที่ใช้บ่อย (โหมดช่วงวันที่) ----------
        get presets() {
            const t = this.today;
            const [y, m, d] = parts(t);
            const list = [
                ['วันนี้', t, t],
                ['เมื่อวาน', add(t, -1), add(t, -1)],
                ['7 วันล่าสุด', add(t, -6), t],
                ['เดือนนี้', make(y, m - 1, 1), make(y, m, 0)],
                ['เดือนก่อน', make(y, m - 2, 1), make(y, m - 1, 0)],
            ];
            if (this.cutoff) {
                const c = d > this.cutoff ? m : m - 1; // เดือนงวดปัจจุบัน (0–11)
                list.push([`รอบนี้ (${this.cutoff + 1}–${this.cutoff})`, make(y, c - 1, this.cutoff + 1), make(y, c, this.cutoff)]);
                list.push(['รอบก่อน', make(y, c - 2, this.cutoff + 1), make(y, c - 1, this.cutoff)]);
            }
            return list.map(([label, from, until]) => ({ label, value: { from, until }, on: this.range.from === from && this.range.until === until }));
        },

        // ลูกศรคีย์บอร์ดในตาราง
        move(event) {
            const columns = this.panel === 'day' ? 7 : 3;
            const delta = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -columns, ArrowDown: columns }[event.key];
            if (!delta) return;
            event.preventDefault();
            const cells = [...this.$refs.pop.querySelectorAll('[data-cell]')];
            const next = cells[cells.indexOf(document.activeElement) + delta];
            if (next && !next.disabled) next.focus();
        },
    }));
});
