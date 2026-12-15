<x-filament-panels::page>
    <x-filament::tabs label="ประเภทงานค้าง">
        @foreach (static::kinds() as $key => $kind)
            <x-filament::tabs.item tag="a" :href="static::getUrl(['kind' => $key])" :active="$key === $this->kind" :badge="$kind['count'] ?: null" badge-color="warning">
                {{ $kind['label'] }}
            </x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>

    {{ $this->table }}
</x-filament-panels::page>
