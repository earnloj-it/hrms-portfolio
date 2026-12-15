@extends('liff.layout')
@section('title', 'ข่าวสาร')
@section('content')
    <section class="list">
        @forelse ($items as $item)
            @php($read = $reads->get($item->id))
            <a href="{{ route('liff.news.show', $item->id) }}">
                <i class="chip hr"><svg class="ic" aria-hidden="true"><use href="#i-news"/></svg></i>
                <div><span style="{{ $read ? '' : 'font-weight:600' }}">{{ $item->title }}</span>
                    <small>{{ $thai($item->published_at, 'D MMM') }} {{ $item->published_at->year + 543 }}
                        @if ($item->requires_ack && ! $read?->acknowledged_at)<span class="badge pending">รอรับทราบ</span>
                        @elseif ($item->requires_ack)<span class="badge approved">รับทราบแล้ว</span>
                        @elseif (! $read)<span class="badge pending">ใหม่</span>@endif</small></div>
                <svg class="ic" aria-hidden="true"><use href="#i-go"/></svg>
            </a>
        @empty
            <p class="muted">ยังไม่มีประกาศ</p>
        @endforelse
    </section>
@endsection
