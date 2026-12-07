<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#10121b">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>{{ $title }} | تاپین</title>
  <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
  <link rel="stylesheet" href="{{ asset('style.css') }}">
  @stack('head')
</head>
<body data-section="{{ $section }}" data-postal="{{ route('postal') }}" data-woocommerce="{{ route('woocommerce') }}">
  <div class="shell">
    <aside class="sidebar">
      <a class="brand" href="{{ rtrim(route('home'), '/') . '/' }}" aria-label="داشبورد تاپین">
        <img class="brand-mark" src="{{ asset('favicon.svg') }}" alt="">
        <span>تاپین<small>سامانه داخلی</small></span>
      </a>
      <nav class="section-nav" aria-label="بخش‌های داشبورد">
        @foreach (['home' => ['home', 'خانه'], 'postal' => ['postal', 'تست API تاپین'], 'woocommerce' => ['woocommerce', 'بررسی ووکامرس'], 'financial' => ['financial.index', 'گزارش‌گیری مالی']] as $key => [$route, $label])
          <a href="{{ $key === 'home' ? rtrim(route($route), '/') . '/' : route($route) }}" @if($section === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
      </nav>
      @if (in_array($section, ['postal', 'woocommerce'], true))
        <nav id="nav" class="service-nav" aria-label="سرویس‌ها" @if($section === 'woocommerce') hidden @endif></nav>
        <div class="sidebar-tools">
          <button class="connection-index" id="connection-index" type="button">لیست اتصال‌ها</button>
          <button class="settings-entry" id="settings-entry" type="button" aria-haspopup="dialog">تنظیمات</button>
        </div>
      @endif
      @if (config('tapin.dashboard_password') !== '')
        <form class="logout" action="{{ route('logout') }}" method="post">
          @csrf
          <button type="submit">خروج از داشبورد</button>
        </form>
      @endif
    </aside>
    <main>
      @yield('content')
    </main>
  </div>
</body>
</html>
