@extends('layouts.dashboard', ['section' => 'home', 'title' => 'داشبورد'])
@section('content')
@php($homeAccess = \App\Http\Middleware\DashboardAccess::permissions(request()))
<header class="hero home-hero">
  <div class="hero-copy">
    <h1>داشبورد تاپین</h1>
    <p>ابزارهای در دسترس حساب شما</p>
  </div>
  <div class="hero-art" aria-hidden="true">
    <i class="orbit orbit-outer"></i><i class="orbit orbit-inner"></i>
    <div class="art-center"><img src="{{ asset('favicon.svg') }}" alt=""></div>
    <span class="art-node art-node-post">@include('partials.icon', ['icon' => 'postal'])</span>
    <span class="art-node art-node-store">@include('partials.icon', ['icon' => 'woocommerce'])</span>
    <span class="art-node art-node-report">@include('partials.icon', ['icon' => 'financial'])</span>
  </div>
</header>
<nav class="home-cards" aria-label="ابزارها">
  @foreach ([
    ['postal', 'postal', 'postal', 'تست API تاپین', 'تست درخواست‌های پست، تیپاکس و قطاربار'],
    ['woocommerce', 'woocommerce', 'view.woo', 'بررسی ووکامرس', 'بررسی اتصال فروشگاه و مدیریت سفارش‌ها'],
    ['financial.index', 'financial', 'view.financial', 'گزارش‌گیری مالی', 'مغایرت‌گیری کیف پول و دریافت گزارش Excel'],
    ['wallet.index', 'wallet', 'wallet', 'بررسی کسر کیف پول', 'مقایسهٔ شارژ فروشگاه قبل و بعد از ثبت سفارش پست'],
    ['users.index', 'users', 'users', 'کاربران', 'تعریف حساب و تنظیم دسترسی‌ها'],
  ] as [$route, $icon, $permission, $label, $description])
    @continue(!$homeAccess->allows($permission))
    <a class="panel home-card home-card-{{ $icon }}" href="{{ route($route) }}">
      <div class="card-top">
        <span class="home-icon">@include('partials.icon', ['icon' => $icon])</span>
        <span class="card-arrow">@include('partials.icon', ['icon' => 'arrow'])</span>
      </div>
      <div><h2>{{ $label }}</h2><p>{{ $description }}</p></div>
    </a>
  @endforeach
</nav>
@if(!$homeAccess->allows('postal') && !$homeAccess->allows('view.woo') && !$homeAccess->allows('view.financial') && !$homeAccess->allows('wallet') && !$homeAccess->allows('users'))
  <p class="panel muted">برای این حساب هنوز دسترسی‌ای تعریف نشده است.</p>
@endif
@endsection
