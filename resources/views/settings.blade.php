@extends('layouts.dashboard', ['title' => 'تنظیمات'])
@php($access = \App\Http\Middleware\DashboardAccess::permissions(request()))
@push('head')
@if($access->tester())
<script type="module" src="{{ asset('app.js') }}?v=12"></script>
@endif
@endpush
@section('content')
<header class="hero service-hero">
  <div class="hero-copy"><h1>تنظیمات</h1></div>
  <div class="hero-mark" aria-hidden="true">@include('partials.icon', ['icon' => 'settings'])</div>
</header>
<div class="settings-content">
  @if($access->tester())
    <section class="panel">
      <h2>زمان انتظار درخواست</h2>
      <form id="settings-form">
        <label>زمان انتظار پاسخ (ثانیه)
          <input id="settings-timeout" type="number" min="1" max="60" step="1" value="18" dir="ltr" required>
        </label>
        <button type="submit" class="primary">ذخیره</button>
      </form>
      <p class="status" id="settings-status" role="status"></p>
    </section>
    <section class="panel">
      <h2>لیست اتصال‌ها</h2>
      <div id="settings-connections" class="connection-groups" data-services="{{ json_encode($access->tester()) }}">
        <p class="muted" role="status">در حال دریافت اتصال‌ها…</p>
      </div>
    </section>
  @endif
  @if($access->allows('users'))
    <section class="panel">
      <h2>کاربران</h2>
      <a class="button secondary" href="{{ route('users.index') }}">مدیریت کاربران</a>
    </section>
  @endif
</div>
@endsection
