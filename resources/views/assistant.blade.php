@extends('layouts.dashboard', ['section' => 'assistant', 'title' => 'دستیار دانشنامه'])
@push('head')
<link rel="stylesheet" href="{{ asset('assistant.css') }}?v=2">
<script type="module" src="{{ asset('assistant.js') }}?v=3"></script>
@endpush
@section('content')
<div id="assistant"
     data-chat="{{ route('assistant.chat') }}"
     data-chat-timeout="{{ \App\Services\Assistant\ModelClient::browserTimeoutSeconds() }}"
     data-knowledge="{{ route('assistant.knowledge') }}"
     data-rules="{{ route('assistant.rules') }}">
  <section class="assistant-chat" aria-labelledby="assistant-chat-title">
    <header class="assistant-header">
      <div class="assistant-identity">
        <span class="assistant-mark">@include('partials.icon', ['icon' => 'assistant'])</span>
        <h1 id="assistant-chat-title">دستیار دانشنامه</h1>
      </div>
      <div class="assistant-header-actions">
        <button type="button" class="secondary" id="assistant-new">گفتگوی تازه</button>
        <details class="assistant-menu">
          <summary aria-label="گزینه‌های دستیار" title="گزینه‌های دستیار">⋯</summary>
          <div class="panel">
            <button type="button" id="assistant-library">دانشنامه</button>
            <button type="button" id="assistant-rules">قوانین کلی</button>
          </div>
        </details>
      </div>
    </header>
    <div class="assistant-conversation">
      <div id="assistant-welcome" class="assistant-welcome">
        <span class="assistant-mark">@include('partials.icon', ['icon' => 'assistant'])</span>
        <h2>چطور می‌تونم کمکت کنم؟</h2>
        <p>سؤال بپرس، یک فایل بفرست یا چیزی تازه به من بگو.</p>
      </div>
      <div class="assistant-thread" id="assistant-thread" role="log" aria-label="پیام‌ها"></div>
    </div>
    <form id="assistant-form">
      <div class="assistant-file" id="assistant-file-chip" hidden>
        <span id="assistant-file-name"></span>
        <button type="button" class="secondary" id="assistant-clear-file" aria-label="برداشتن پیوست">×</button>
      </div>
      <label class="assistant-sr" for="assistant-message">پیام</label>
      <textarea id="assistant-message" maxlength="80000" rows="2" placeholder="پیامت را بنویس…"></textarea>
      <div class="assistant-composer-actions">
        <input type="file" id="assistant-file" hidden accept=".txt,.md,.markdown,.csv,.xls,.xlsx{{ config('assistant.vision') ? ',.jpg,.jpeg,.png,.webp' : '' }}">
        <button type="button" class="secondary assistant-attach" id="assistant-attach">پیوست</button>
        <button type="submit" class="primary" id="assistant-send">ارسال</button>
      </div>
      <p class="status" id="assistant-status" role="status"></p>
    </form>
  </section>
  <dialog id="assistant-library-dialog" class="assistant-knowledge" aria-labelledby="assistant-knowledge-title">
    <div class="topline"><h2 id="assistant-knowledge-title">دانشنامه</h2><form method="dialog"><button>بستن</button></form></div>
    <label>جست‌وجوی دانشنامه<input type="search" maxlength="250" id="assistant-search" placeholder="عنوان یا کلمهٔ کلیدی"></label>
    <div id="assistant-entries"></div>
    <button type="button" class="secondary" id="assistant-more" hidden>نمایش بیشتر</button>
    <p class="status" id="assistant-library-status" role="status"></p>
  </dialog>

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
