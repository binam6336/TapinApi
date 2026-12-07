@extends('layouts.dashboard', ['section' => 'home', 'title' => 'داشبورد'])
@section('content')
<header class="hero"><div><p class="eyebrow">سامانه داخلی تاپین</p><h1>داشبورد</h1></div></header>
<div class="home-cards">
  <a class="panel home-card" href="{{ route('postal') }}">
    <img src="{{ asset('post.svg') }}" alt="" width="44" height="44">
    <h2>تست API تاپین</h2>
    <p>ارسال درخواست‌های پست، تیپاکس و قطاربار.</p>
  </a>
  <a class="panel home-card" href="{{ route('woocommerce') }}">
    <span class="home-icon" aria-hidden="true">W</span>
    <h2>بررسی ووکامرس</h2>
    <p>تست اتصال فروشگاه، بررسی وضعیت و مدیریت سفارش‌ها.</p>
  </a>
  <a class="panel home-card" href="{{ route('financial.index') }}">
    <span class="home-icon" aria-hidden="true">∑</span>
    <h2>گزارش‌گیری مالی</h2>
    <p>مغایرت‌گیری کیف پول و دریافت گزارش Excel.</p>
  </a>
</div>
@endsection
