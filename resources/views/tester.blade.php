@extends('layouts.dashboard', ['title' => $section === 'postal' ? 'تست API تاپین' : 'بررسی ووکامرس'])
@push('head')
<script type="module" src="{{ asset('app.js') }}"></script>
@endpush
@section('content')
<header class="hero">
  <div>
    <p class="eyebrow">{{ $section === 'postal' ? 'تست API تاپین' : 'بررسی فروشگاه' }}</p>
    <h1 id="service-title">{{ $section === 'postal' ? 'پست' : 'ووکامرس' }}</h1>
    <p id="service-description"></p>
  </div>
  <div class="hero-mark" aria-hidden="true"><span id="hero-icon"></span></div>
</header>
<div class="workspace" id="workspace"></div>
@endsection
