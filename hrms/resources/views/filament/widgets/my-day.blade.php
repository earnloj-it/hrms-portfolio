<x-filament-widgets::widget>
    @php
        $week = $this->week();
        $balances = $this->leaveBalances();
    @endphp
    <div class="pb-panel pb-myday" wire:poll.120s>
        <div class="pb-panel-head">
            <h3>เวลาของฉัน · 7 วันล่าสุด</h3>
            <div class="pb-shortcuts">
                @foreach ($this->shortcuts() as $shortcut)
                    <a href="{{ $shortcut['url'] }}" class="pb-link-btn {{ $shortcut['primary'] ? 'is-primary' : '' }}">{{ $shortcut['label'] }}</a>
                @endforeach
            </div>
        </div>

        <div class="pb-tl" style="--name-col:96px;--total-col:64px">
            <div class="pb-tl-axis" aria-hidden="true" style="position:static;background:none">
                <span></span>
                <div class="pb-tl-ticks">@foreach (range(6, 19) as $hour)<span>{{ sprintf('%02d', $hour) }}</span>@endforeach</div>
                <span></span>
            </div>
            @foreach ($week as $row)
                <div class="pb-tl-row">
                    <div class="pb-tl-who" style="{{ $loop->first ? 'font-weight:700' : '' }}">
                        {{ $loop->first ? 'วันนี้' : $row['date']->locale('th')->isoFormat('dd D MMM') }}
                    </div>
                    <x-time-bar :bar="$row['bar']" :tall="$loop->first" />
                    <div class="pb-tl-total {{ in_array($row['total'], ['ขาด', 'ไม่ครบ']) ? 'is-bad' : ($row['total'] === 'หยุด' || $row['total'] === '—' ? 'is-muted' : '') }}">{{ $row['total'] }}</div>
                </div>
            @endforeach
        </div>

        @if ($balances->isNotEmpty())
            <div class="pb-quota">
                @foreach ($balances as $balance)
                    <div class="pb-quota-item">
                        <div class="pb-quota-label"><span>{{ $balance['name'] }}</span><b>เหลือ {{ rtrim(rtrim(number_format($balance['remaining'], 1), '0'), '.') }} วัน</b></div>
                        {{-- แท่งโควตา: ใช้แล้ว (ทึบ) + รออนุมัติ (ลายประ) บนสิทธิ์ทั้งปี --}}
                        <div class="pb-quota-track" role="img" aria-label="ใช้แล้ว {{ $balance['used'] }} รออนุมัติ {{ $balance['pending'] }} จากสิทธิ์ {{ $balance['entitlement'] }} วัน">
                            <i style="width:{{ min(100, $balance['used'] / $balance['entitlement'] * 100) }}%"></i>
                            <i class="is-pending" style="width:{{ min(100, $balance['pending'] / $balance['entitlement'] * 100) }}%"></i>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-filament-widgets::widget>
