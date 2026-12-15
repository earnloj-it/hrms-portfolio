@extends('liff.layout')
@section('title', $page['title'])
@section('content')
    <section>
        <h2>ยังไม่เปิดใช้</h2>
        <p>{{ $page['what'] }}</p>
        <p class="muted">{{ $page['when'] }}</p>
    </section>
@endsection
