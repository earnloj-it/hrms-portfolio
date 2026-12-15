<nav class="tabs" aria-label="ข้อมูลของฉัน">
    @foreach (['liff.me' => 'สรุป', 'liff.calendar' => 'ปฏิทิน', 'liff.stats' => 'สถิติ', 'liff.history' => 'ประวัติ'] as $name => $label)
        <a href="{{ route($name) }}" @if (request()->routeIs($name)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
