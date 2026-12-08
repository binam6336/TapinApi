@extends('layouts.dashboard', ['title' => $section === 'postal' ? 'تست API تاپین' : 'بررسی ووکامرس'])
@push('head')
<script type="module" src="{{ asset('app.js') }}?v=3"></script>
@endpush
@section('content')
<header class="hero service-hero">
  <div class="hero-copy">
    @if($section === 'postal')<p class="eyebrow">تست API تاپین</p>@endif
    <h1 id="service-title">{{ $section === 'postal' ? 'پست' : 'ووکامرس' }}</h1>
    <p id="service-description"></p>
  </div>
  <div class="hero-mark" aria-hidden="true"><span id="hero-icon"></span></div>
</header>
<nav id="nav" class="service-nav" data-services="{{ json_encode(\App\Http\Middleware\DashboardAccess::permissions(request())->tester()) }}" aria-label="سرویس‌ها" @if($section === 'woocommerce') hidden @endif></nav>
<div class="workspace" id="workspace"></div>
@endsection
