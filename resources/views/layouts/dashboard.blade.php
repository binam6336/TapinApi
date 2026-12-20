<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#11151a">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>{{ $title }} | تاپین</title>
  <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
  <link rel="stylesheet" href="{{ asset('style.css') }}?v=20">
  @stack('head')
</head>
@php($navigationAccess = \App\Http\Middleware\DashboardAccess::permissions(request()))
<body data-section="{{ $section }}" data-postal="{{ route('postal') }}" data-woocommerce="{{ route('woocommerce') }}" data-mixin="{{ route('mixin') }}">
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
        @foreach (config('dashboard.groups') as $group => [$category, $links])
          @php($visible = array_filter($links, fn ($link) => $navigationAccess?->allows($link[2])))
          @continue(!$visible)
          <div class="navigation-category" role="group" aria-labelledby="nav-{{ $group }}">
            <h2 class="category-title" id="nav-{{ $group }}" lang="en" dir="ltr">{{ $category }}</h2>
            @foreach ($visible as [$route, $icon, $permission, $label])
              <a href="{{ route($route) }}" @if($section === $icon || ($section === 'users' && $icon === 'settings')) aria-current="page" @endif>
                @include('partials.icon', ['icon' => $icon]) {{ $label }}
              </a>
            @endforeach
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
      <nav class="topbar" aria-label="مسیر صفحه">
        <a href="{{ route('home') }}">تاپین</a>
        <span aria-hidden="true">‹</span>
        <strong aria-current="page">{{ $title }}</strong>
        <label class="mode-toggle" title="روشنایی بیشتر">
          <input type="checkbox" aria-label="روشنایی بیشتر">
          <span aria-hidden="true">☼</span>
        </label>
      </nav>
      @yield('content')
    </main>
  </div>
</body>
</html>
