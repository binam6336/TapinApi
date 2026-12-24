@extends('layouts.dashboard', ['title' => match($section) { 'postal' => 'تست API تاپین', 'mixin' => 'بررسی میکسین', default => 'بررسی ووکامرس' }])
@push('head')
<script type="module" src="{{ asset('app.js') }}?v=11"></script>
@endpush
@section('content')
<header class="hero service-hero">
  <div class="hero-copy">
    @if($section === 'postal')<p class="eyebrow">تست API تاپین</p>@endif
    <h1 id="service-title">{{ match($section) { 'postal' => 'پست', 'mixin' => 'میکسین', default => 'ووکامرس' } }}</h1>
    <p id="service-description"></p>
  </div>
  <div class="hero-mark" aria-hidden="true"><span id="hero-icon"></span></div>
</header>
<nav id="nav" class="service-nav" data-services="{{ json_encode(\App\Http\Middleware\DashboardAccess::permissions(request())->tester()) }}" aria-label="سرویس‌ها" @if($section !== 'postal') hidden @endif></nav>
<div class="workspace" id="workspace"></div>
@endsection
