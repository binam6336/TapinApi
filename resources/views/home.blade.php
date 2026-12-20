@extends('layouts.dashboard', ['section' => 'home', 'title' => 'داشبورد'])
@push('head')
<script src="{{ asset('dashboard-motion.js') }}?v=2" defer></script>
@endpush
@section('content')
@php
  $homeAccess = \App\Http\Middleware\DashboardAccess::permissions(request());
  $tools = [];
  foreach (config('dashboard.groups') as [$category, $links]) {
    foreach ($links as $link) {
      if ($homeAccess->allows($link[2])) $tools[] = [$category, ...$link];
    }
  }
@endphp
<header class="hero home-hero">
  <div class="hero-copy">
    <h1>داشبورد تاپین</h1>
    <p>ابزارهای در دسترس حساب شما</p>
    @if($homeAccess->allows('postal'))
      <a class="button primary hero-action" href="{{ route('postal') }}">ورود به ابزار تست API @include('partials.icon', ['icon' => 'arrow'])</a>
    @endif
  </div>
  <div class="hero-art" aria-hidden="true">
    <div class="hub-platform"></div>
    <div class="orbit orbit-outer">
      <span class="art-node art-node-post">@include('partials.icon', ['icon' => 'postal'])</span>
      <span class="art-node art-node-report">@include('partials.icon', ['icon' => 'financial'])</span>
    </div>
    <div class="orbit orbit-inner">
      <span class="art-node art-node-store">@include('partials.icon', ['icon' => 'woocommerce'])</span>
      <span class="art-node art-node-mixin">@include('partials.icon', ['icon' => 'mixin'])</span>
    </div>
    <div class="art-center"><img src="{{ asset('favicon.svg') }}" alt=""></div>
  </div>
</header>
@if($tools)
  <div class="tool-heading">
    <h2 id="tool-heading">ابزارهای عملیات</h2>
    <span>{{ strtr((string) count($tools), ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']) }} ابزار</span>
  </div>
  <div class="home-cards" aria-labelledby="tool-heading">
    @foreach ($tools as [$category, $route, $icon, $permission, $label, $description])
      @php($wide = in_array($icon, ['postal', 'woocommerce'], true))
      <div class="home-card-slot{{ $wide ? ' home-card-slot-wide' : '' }}">
        <a class="panel home-card home-card-{{ $icon }}{{ $wide ? ' home-card-wide' : '' }}" href="{{ route($route) }}">
          @if($wide)
            <span class="home-icon">@include('partials.icon', ['icon' => $icon])</span>
          @else
            <div class="card-top">
              <span class="home-icon">@include('partials.icon', ['icon' => $icon])</span>
              <span class="card-arrow">@include('partials.icon', ['icon' => 'arrow'])</span>
            </div>
          @endif
          <div class="home-card-copy">
            <span class="home-card-category" lang="en" dir="ltr">{{ $category }}</span>
            <h3>{{ $label }}</h3>
            <p>{{ $description }}</p>
          </div>
          @if($wide)
            <span class="card-arrow">@include('partials.icon', ['icon' => 'arrow'])</span>
          @endif
        </a>
      </div>
    @endforeach
  </div>
@else
  <p class="panel muted home-empty">برای این حساب هنوز دسترسی‌ای تعریف نشده است.</p>
@endif
@endsection
