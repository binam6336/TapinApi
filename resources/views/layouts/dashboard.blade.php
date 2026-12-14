<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#11151a">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>{{ $title }} | تاپین</title>
  <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
  <link rel="stylesheet" href="{{ asset('style.css') }}?v=8">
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
        <a href="{{ rtrim(route('home'), '/') . '/' }}" @if($section === 'home') aria-current="page" @endif>
          @include('partials.icon', ['icon' => 'home']) خانه
        </a>
        @php($testerTools = in_array($section, ['postal', 'woocommerce'], true))
        @foreach (config('dashboard.groups') as $group => [$category, $links])
          @php($visible = array_filter($links, fn ($link) => $navigationAccess?->allows($link[2])))
          @php($showTools = $testerTools && $group === 'settings')
          @continue(!$visible && !$showTools)
          <div class="navigation-category" role="group" aria-labelledby="nav-{{ $group }}">
            <h2 class="category-title" id="nav-{{ $group }}" lang="en" dir="ltr">{{ $category }}</h2>
            @foreach ($visible as [$route, $icon, $permission, $label])
              <a href="{{ route($route) }}" @if($section === $icon) aria-current="page" @endif>
                @include('partials.icon', ['icon' => $icon]) {{ $label }}
              </a>
            @endforeach
            @if ($showTools)
              <div class="sidebar-tools">
                <button class="connection-index" id="connection-index" type="button">@include('partials.icon', ['icon' => 'connections'])لیست اتصال‌ها</button>
                <button class="settings-entry" id="settings-entry" type="button" aria-haspopup="dialog">@include('partials.icon', ['icon' => 'settings'])تنظیمات درخواست</button>
              </div>
            @endif
          </div>
        @endforeach
      </nav>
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
