<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#11151a">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>{{ $title }} | تاپین</title>
  <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
  <link rel="stylesheet" href="{{ asset('style.css') }}?v=7">
  @stack('head')
</head>
@php($navigationAccess = \App\Http\Middleware\DashboardAccess::permissions(request()))
<body data-section="{{ $section }}" data-postal="{{ route('postal') }}" data-woocommerce="{{ route('woocommerce') }}">
  <div class="shell">
    <aside class="sidebar">
      <a class="brand" href="{{ rtrim(route('home'), '/') . '/' }}" aria-label="داشبورد تاپین">
        <img class="brand-mark" src="{{ asset('favicon.svg') }}" alt="">
        <span>تاپین<span class="brand-caption">میز کار عملیات</span></span>
      </a>
      <nav class="section-nav" aria-label="بخش‌های داشبورد">
        @foreach (['home' => ['home', 'خانه', 'خانه', null], 'postal' => ['postal', 'تست API تاپین', 'تست API', 'postal'], 'woocommerce' => ['woocommerce', 'بررسی ووکامرس', 'ووکامرس', 'view.woo'], 'financial' => ['financial.index', 'گزارش‌گیری مالی', 'گزارش مالی', 'view.financial'], 'wallet' => ['wallet.index', 'بررسی کسر کیف پول', 'کیف پول', 'wallet'], 'users' => ['users.index', 'کاربران', 'کاربران', 'users']] as $key => [$route, $label, $compactLabel, $permission])
          @continue($permission !== null && !$navigationAccess?->allows($permission))
          <a href="{{ $key === 'home' ? rtrim(route($route), '/') . '/' : route($route) }}" aria-label="{{ $label }}" @if($section === $key) aria-current="page" @endif>
            @include('partials.icon', ['icon' => $key])
            <span class="nav-label">{{ $label }}</span>
            <span class="nav-short" aria-hidden="true">{{ $compactLabel }}</span>
          </a>
        @endforeach
      </nav>
      @if (in_array($section, ['postal', 'woocommerce'], true))
        <div class="sidebar-tools">
          <button class="connection-index" id="connection-index" type="button">@include('partials.icon', ['icon' => 'connections'])لیست اتصال‌ها</button>
          <button class="settings-entry" id="settings-entry" type="button" aria-haspopup="dialog">@include('partials.icon', ['icon' => 'settings'])تنظیمات</button>
        </div>
      @endif
      @if (\App\Http\Middleware\DashboardAccess::password() !== '')
        <form class="logout" action="{{ route('logout') }}" method="post">
          @csrf
          <button type="submit" aria-label="خروج از داشبورد" title="خروج از داشبورد">@include('partials.icon', ['icon' => 'logout'])<span>خروج از داشبورد</span></button>
        </form>
      @endif
    </aside>
    <main>
      @yield('content')
    </main>
  </div>
</body>
</html>
