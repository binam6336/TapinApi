@extends('layouts.dashboard', ['section' => 'home', 'title' => 'داشبورد'])
@section('content')
@php($homeAccess = \App\Http\Middleware\DashboardAccess::permissions(request()))
<header class="hero home-hero">
  <div class="hero-copy">
    <h1>داشبورد تاپین</h1>
    <p>ابزارهای در دسترس حساب شما</p>
  </div>
  <div class="hero-art" aria-hidden="true">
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
<div class="home-cards" aria-label="ابزارها">
  @foreach (config('dashboard.groups') as [$category, $links])
    @foreach ($links as [$route, $icon, $permission, $label, $description])
      @continue(!$homeAccess->allows($permission))
      <a class="panel home-card home-card-{{ $icon }}" href="{{ route($route) }}">
        <div class="card-top">
          <span class="home-icon">@include('partials.icon', ['icon' => $icon])</span>
          <span class="card-arrow">@include('partials.icon', ['icon' => 'arrow'])</span>
        </div>
        <div>
          <span class="home-card-category" lang="en" dir="ltr">{{ $category }}</span>
          <h2>{{ $label }}</h2>
          <p>{{ $description }}</p>
        </div>
      </a>
    @endforeach
  @endforeach
</div>
@if(!$homeAccess->allows('postal') && !$homeAccess->allows('view.woo') && !$homeAccess->allows('view.mixin') && !$homeAccess->allows('view.financial') && !$homeAccess->allows('wallet') && !$homeAccess->allows('settings'))
  <p class="panel muted">برای این حساب هنوز دسترسی‌ای تعریف نشده است.</p>
@endif
@endsection
