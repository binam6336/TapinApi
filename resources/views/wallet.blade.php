@extends('layouts.dashboard', ['section' => 'wallet', 'title' => 'بررسی کسر کیف پول'])
@push('head')
<script type="module" src="{{ asset('wallet.js') }}?v=3"></script>
@endpush
@section('content')
<header class="hero service-hero">
  <div class="hero-copy">
    <h1>بررسی کسر کیف پول</h1>
    <p>موجودی فروشگاه را قبل و بعد از ثبت سفارش پست مقایسه کنید.</p>
  </div>
  <div class="hero-mark" aria-hidden="true">@include('partials.icon', ['icon'=>'wallet'])</div>
</header>

<div class="workspace wallet-workspace">
<form id="wallet-form" class="panel wallet-form" data-run="{{ route('wallet.run') }}">
  <div class="topline">
    <h2>ثبت سفارش پست</h2>
    <a class="button secondary" href="{{ route('postal') }}#post">اتصال‌های پست</a>
  </div>
  <label>اتصال ذخیره‌شدهٔ پست
    <select id="wallet-profile" required disabled><option value="">در حال دریافت اتصال‌ها…</option></select>
  </label>
  <div class="endpoint-title"><span class="method" data-method="POST">POST</span><code dir="ltr">{{ $endpoint['url'] }}</code></div>
  <label>بدنهٔ درخواست (JSON)
    <textarea id="wallet-body" dir="ltr" spellcheck="false" rows="14" required>{{ json_encode($endpoint['body'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) }}</textarea>
  </label>
  <div class="actions">
    <button class="primary" type="submit" id="wallet-submit" disabled>ثبت سفارش و بررسی کسر</button>
    <button class="secondary" type="button" id="wallet-new-id" disabled>شناسهٔ جدید سفارش</button>
    <button class="secondary" type="button" id="wallet-reset" disabled>بازنشانی JSON</button>
  </div>
  <p class="status" id="wallet-status" role="status"></p>
</form>

<div class="wallet-output">
<section class="panel wallet-empty">
  <h2>نتیجهٔ بررسی</h2>
  <p class="muted">نتیجه پس از ثبت سفارش و دریافت موجودی نمایش داده می‌شود.</p>
</section>
<section id="wallet-credit-failure" class="panel wallet-result" aria-labelledby="wallet-credit-title" hidden>
  <div class="topline"><h2 id="wallet-credit-title"></h2><span class="badge" id="wallet-credit-http" dir="ltr" hidden></span></div>
  <pre id="wallet-credit-response" dir="ltr" tabindex="0"></pre>
</section>

<section id="wallet-result" class="wallet-result" aria-labelledby="wallet-result-title" hidden>
  <h2 id="wallet-result-title">نتیجهٔ بررسی</h2>
  <dl class="wallet-metrics">
    <div class="panel"><dt>شارژ پنل قبل از ثبت</dt><dd id="wallet-before"></dd></div>
    <div class="panel"><dt>هزینهٔ سفارش</dt><dd id="wallet-cost"></dd><small>جمع کل اعلام‌شدهٔ تاپین</small></div>
    <div class="panel"><dt>شارژ پنل بعد از ثبت</dt><dd id="wallet-after"></dd></div>
    <div class="panel wallet-difference"><dt>میزان کسرشده</dt><dd id="wallet-deducted"></dd></div>
  </dl>
  <p class="status" id="wallet-balance-status"></p>
  <section class="panel" aria-labelledby="wallet-response-title">
    <div class="topline"><h2 id="wallet-response-title">پاسخ ثبت سفارش</h2><span class="badge" id="wallet-http" hidden></span></div>
    <p class="muted wallet-id" id="wallet-manual-id-row" hidden>شناسهٔ دستی سفارش <bdi id="wallet-manual-id"></bdi></p>
    <pre id="wallet-response" dir="ltr" tabindex="0"></pre>
  </section>
</section>
</div>
</div>
@endsection
