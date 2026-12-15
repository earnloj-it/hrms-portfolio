{{-- แผนที่ปักหมุดจุดลงเวลา: คลิก/ลากหมุด → เติม latitude/longitude ในฟอร์ม · วงกลม = รัศมี --}}
<div
    wire:ignore
    x-data="{
        map: null, marker: null, circle: null,
        lat: $wire.$entangle('data.latitude'),
        lng: $wire.$entangle('data.longitude'),
        radius: $wire.$entangle('data.radius_m'),
        async init() {
            if (!window.L) {
                await new Promise((resolve) => {
                    const css = document.createElement('link');
                    css.rel = 'stylesheet'; css.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
                    document.head.appendChild(css);
                    const js = document.createElement('script');
                    js.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js'; js.onload = resolve;
                    document.head.appendChild(js);
                });
            }
            const has = this.lat && this.lng;
            const start = has ? [parseFloat(this.lat), parseFloat(this.lng)] : [7.8804, 98.3923]; // ภูเก็ต
            this.map = L.map(this.$refs.map).setView(start, has ? 17 : 11);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(this.map);
            if (has) this.draw(start);
            this.map.on('click', (e) => this.set(e.latlng));
            this.$watch('lat', () => this.sync());
            this.$watch('lng', () => this.sync());
            this.$watch('radius', () => this.circle && this.circle.setRadius(parseFloat(this.radius) || 150));
        },
        set(latlng) {
            this.lat = latlng.lat.toFixed(7); this.lng = latlng.lng.toFixed(7);
            this.draw([latlng.lat, latlng.lng]);
        },
        sync() {
            const lat = parseFloat(this.lat), lng = parseFloat(this.lng);
            if (!isNaN(lat) && !isNaN(lng)) { this.draw([lat, lng]); this.map.panTo([lat, lng]); }
        },
        draw(pos) {
            const r = parseFloat(this.radius) || 150;
            if (!this.marker) {
                this.marker = L.marker(pos, { draggable: true }).addTo(this.map);
                this.marker.on('dragend', () => this.set(this.marker.getLatLng()));
                this.circle = L.circle(pos, { radius: r, color: '#2563eb', fillOpacity: .12 }).addTo(this.map);
            } else { this.marker.setLatLng(pos); this.circle.setLatLng(pos); this.circle.setRadius(r); }
        },
        here() {
            navigator.geolocation?.getCurrentPosition((p) => { this.set({ lat: p.coords.latitude, lng: p.coords.longitude }); this.map.setView([p.coords.latitude, p.coords.longitude], 17); });
        }
    }"
>
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem;font-size:.85rem">
        <span style="opacity:.7">คลิกบนแผนที่หรือลากหมุดเพื่อกำหนดตำแหน่ง — วงกลมสีน้ำเงินคือพื้นที่ที่ลงเวลาได้</span>
        <button type="button" x-on:click="here()" style="text-decoration:underline">ใช้ตำแหน่งปัจจุบันของฉัน</button>
    </div>
    <div x-ref="map" style="height:24rem;border-radius:.75rem;z-index:0"></div>
</div>
