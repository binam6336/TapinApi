@extends('layouts.dashboard', ['section' => 'home', 'title' => 'داشبورد'])
@section('content')
<header class="hero home-hero">
  <div class="hero-copy">
    <h1>داشبورد تاپین</h1>
    <p>تست سرویس‌های ارسال، بررسی فروشگاه و گزارش‌های مالی</p>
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
    ['postal', 'postal', 'تست API تاپین', 'تست درخواست‌های پست، تیپاکس و قطاربار'],
    ['woocommerce', 'woocommerce', 'بررسی ووکامرس', 'بررسی اتصال فروشگاه و مدیریت سفارش‌ها'],
    ['financial.index', 'financial', 'گزارش‌گیری مالی', 'مغایرت‌گیری کیف پول و دریافت گزارش Excel'],
    ['assistant.index', 'assistant', 'دستیار دانشنامه', 'پاسخ‌گویی و ثبت دانش از داخل گفتگو'],
  ] as [$route, $icon, $label, $description])
    <a class="panel home-card home-card-{{ $icon }}" href="{{ route($route) }}">
      <div class="card-top">
        <span class="home-icon">@include('partials.icon', ['icon' => $icon])</span>
        <span class="card-arrow">@include('partials.icon', ['icon' => 'arrow'])</span>
      </div>
      <div><h2>{{ $label }}</h2><p>{{ $description }}</p></div>
    </a>
  @endforeach
</nav>
@endsection
