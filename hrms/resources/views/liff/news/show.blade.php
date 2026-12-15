@extends('liff.layout')
@section('title', 'ข่าวสาร')
@section('back', route('liff.news'))
@section('backLabel', 'ข่าวสาร')
@section('content')
    <section>
        <h2>{{ $item->title }}</h2>
        <p class="muted">ประกาศเมื่อ {{ $thai($item->published_at, 'D MMMM') }} {{ $item->published_at->year + 543 }}</p>
        <p style="white-space:pre-line">{{ $item->body }}</p>
        @if ($file && str_ends_with(strtolower($item->attachment_path), '.pdf'))
            <p><a href="{{ $file }}" target="_blank" rel="noopener">เปิดเอกสารแนบ (PDF)</a></p>
        @elseif ($file)
            <a href="{{ $file }}" target="_blank" rel="noopener"><img src="{{ $file }}" alt="เอกสารแนบของประกาศ" style="width:100%;border-radius:12px"></a>
        @endif
    </section>
    @if ($item->requires_ack)
        @if ($read->acknowledged_at)
            <div class="note ok">คุณกดรับทราบแล้วเมื่อ {{ $thai($read->acknowledged_at, 'D MMM HH:mm') }} น.</div>
        @else
            <form method="post" action="{{ route('liff.news.ack', $item->id) }}">@csrf<button style="margin-top:0">รับทราบ</button></form>
        @endif
    @endif
@endsection
