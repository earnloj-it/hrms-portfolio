{{-- ปุ่มสลับมุมมองตามสิทธิ (มุมบนขวา) — เห็นเฉพาะ IT; ดู route view-as --}}
@if (session('view_as') || auth()->user()?->hasRole('super_admin'))
    @php($roles = \Spatie\Permission\Models\Role::whereIn('name', ['super_admin', ...\App\Models\User::VIEW_AS_ROLES])->pluck('label', 'name'))
    <x-filament::dropdown placement="bottom-end">
        <x-slot name="trigger">
            <x-filament::button color="gray" icon="heroicon-o-eye" size="sm">
                มุมมอง: {{ $roles[session('view_as', 'super_admin')] ?? session('view_as') }}
            </x-filament::button>
        </x-slot>
        <x-filament::dropdown.list>
            @foreach ($roles->sortBy(fn ($label, $name) => array_search($name, ['super_admin', ...\App\Models\User::VIEW_AS_ROLES])) as $name => $label)
                <x-filament::dropdown.list.item tag="form" :action="route('view-as')" method="post" name="role" :value="$name"
                    :icon="$name === session('view_as', 'super_admin') ? 'heroicon-m-check' : 'heroicon-o-eye'">
                    {{ $label }}
                </x-filament::dropdown.list.item>
            @endforeach
        </x-filament::dropdown.list>
    </x-filament::dropdown>
@endif
