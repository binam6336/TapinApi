@extends('layouts.dashboard', ['section' => 'assistant', 'title' => 'دستیار دانشنامه'])
@push('head')
<link rel="stylesheet" href="{{ asset('assistant.css') }}">
<script type="module" src="{{ asset('assistant.js') }}"></script>
@endpush
@section('content')
<header class="hero service-hero assistant-hero">
  <div class="hero-copy"><h1>دستیار دانشنامه</h1><p>از دانشنامه سؤال بپرس یا پاسخ و توضیح تازه‌ای برایش بفرست.</p></div>
  <div class="hero-mark" aria-hidden="true">@include('partials.icon', ['icon' => 'assistant'])</div>
</header>
<div id="assistant"
     data-chat="{{ route('assistant.chat') }}"
     data-knowledge="{{ route('assistant.knowledge') }}"
     data-rules="{{ route('assistant.rules') }}">
  <section class="panel assistant-chat" aria-labelledby="assistant-chat-title">
    <div class="topline">
      <h2 id="assistant-chat-title">گفتگو</h2>
      <button type="button" class="secondary" id="assistant-new">گفتگوی تازه</button>
    </div>
    <div class="assistant-thread" id="assistant-thread" role="log" aria-label="پیام‌ها"></div>
    <p id="assistant-welcome" class="muted assistant-welcome">مثلاً بپرس «روال ثبت مرسوله چیست؟» یا بنویس «این متن رو به عنوان دانشنامه سیو کن: …»</p>
    <form id="assistant-form">
      <label for="assistant-message">پیام</label>
      <textarea id="assistant-message" maxlength="80000" rows="3" required placeholder="سؤال، پاسخ یا متن دانشنامه…"></textarea>
      <div class="actions">
        <button type="submit" class="primary" id="assistant-send">ارسال</button>
        <button type="button" class="secondary" id="assistant-save" aria-pressed="false">ذخیره به دانشنامه</button>
      </div>
      <p class="status" id="assistant-status" role="status"></p>
    </form>
  </section>
  <section class="panel assistant-knowledge" aria-labelledby="assistant-knowledge-title">
    <div class="topline"><h2 id="assistant-knowledge-title">دانشنامه</h2><button class="secondary" type="button" id="assistant-rules">قوانین کلی</button></div>
    <label>جست‌وجوی دانشنامه<input type="search" maxlength="250" id="assistant-search" placeholder="عنوان یا کلمهٔ کلیدی"></label>
    <div id="assistant-entries"></div>
    <button type="button" class="secondary" id="assistant-more" hidden>نمایش بیشتر</button>
    <p class="status" id="assistant-library-status" role="status"></p>
  </section>

  <dialog id="assistant-entry-dialog" aria-labelledby="assistant-entry-title">
    <div class="topline"><h2 id="assistant-entry-title">رکورد دانشنامه</h2><form method="dialog"><button>بستن</button></form></div>
    <form id="assistant-entry-form" class="assistant-dialog-form">
      <label>عنوان<input name="title" maxlength="240" required></label>
      <label>متن<textarea name="body" maxlength="80000" rows="10" required></textarea></label>
      <div class="actions"><button type="submit" class="primary">ذخیرهٔ تغییرات</button><button type="button" class="danger" id="assistant-delete">حذف رکورد</button></div>
      <p class="status" id="assistant-entry-status" role="status"></p>
    </form>
  </dialog>
  <dialog id="assistant-rules-dialog" aria-labelledby="assistant-rules-title">
    <div class="topline"><h2 id="assistant-rules-title">قوانین کلی</h2><form method="dialog"><button>بستن</button></form></div>
    <form id="assistant-rules-form" class="assistant-dialog-form">
      <label class="assistant-option"><input name="auto_learn" type="checkbox"> ثبت خودکار اطلاعات تازهٔ پیام کاربر</label>
      <label class="assistant-option"><input name="auto_correct" type="checkbox"> به‌روزرسانی خودکار رکورد با اصلاحیهٔ کاربر</label>
      <label>دستورهای تکمیلی پاسخ‌گویی<textarea name="instructions" maxlength="4000" rows="5" placeholder="مثلاً پاسخ‌ها خلاصه باشند و مراحل به‌ترتیب بیایند."></textarea></label>
      <div class="actions"><button type="submit" class="primary">ذخیرهٔ قوانین</button></div>
      <p class="status" id="assistant-rules-status" role="status"></p>
    </form>
  </dialog>
</div>
@endsection
