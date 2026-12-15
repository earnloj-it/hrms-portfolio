@props(['bar', 'tall' => false])
{{-- แท่งเวลา 1 วัน บนแกน 06–20 น. — $bar มาจาก App\Support\TimeBar::for() --}}
<div class="pb-bar-track {{ $tall ? 'is-tall' : '' }}" role="img" aria-label="{{ $bar['label'] }}">
    @if ($bar['shift'])
        <div class="pb-bar-shift" style="left:{{ $bar['shift']['left'] }}%;width:{{ $bar['shift']['width'] }}%"></div>
    @endif
    @foreach ($bar['segments'] as $segment)
        <div class="pb-bar is-{{ $segment['type'] }}" style="left:{{ $segment['left'] }}%;width:{{ $segment['width'] }}%"></div>
    @endforeach
    @if ($bar['now'] !== null)
        <div class="pb-bar-now-line" style="left:{{ $bar['now'] }}%"></div>
    @endif
</div>
