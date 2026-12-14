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
<div class="home-cards" aria-label="ابزارها">
  @foreach (config('dashboard.groups') as $group => [$category, $links])
    @php($visible = array_filter($links, fn ($link) => $homeAccess->allows($link[2])))
    @continue(!$visible)
    <section class="home-category" aria-labelledby="home-{{ $group }}">
      <h2 class="category-title" id="home-{{ $group }}" lang="en" dir="ltr">{{ $category }}</h2>
      @foreach ($visible as [$route, $icon, $permission, $label, $description])
        <a class="panel home-card home-card-{{ $icon }}" href="{{ route($route) }}">
          <div class="card-top">
            <span class="home-icon">@include('partials.icon', ['icon' => $icon])</span>
            <span class="card-arrow">@include('partials.icon', ['icon' => 'arrow'])</span>
          </div>
          <div><h3>{{ $label }}</h3><p>{{ $description }}</p></div>
        </a>
      @endforeach
    </section>
  @endforeach
</div>
@if(!$homeAccess->allows('postal') && !$homeAccess->allows('view.woo') && !$homeAccess->allows('view.financial') && !$homeAccess->allows('wallet') && !$homeAccess->allows('users'))
  <p class="panel muted">برای این حساب هنوز دسترسی‌ای تعریف نشده است.</p>
@endif
@endsection
