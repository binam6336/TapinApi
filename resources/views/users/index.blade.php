@extends('layouts.dashboard', ['section' => 'users', 'title' => 'کاربران'])
@section('content')
<header class="hero service-hero">
  <div class="hero-copy"><h1>کاربران</h1><p>حساب‌ها و دسترسی‌های داشبورد</p></div>
  @if($access->allows('user.create'))
    <a class="button primary" href="{{ route('users.create') }}">افزودن کاربر</a>
  @endif
</header>

@if(session('users_status'))
  <p class="status ok" role="status">{{ session('users_status') }}</p>
@endif

<section class="user-list" aria-label="حساب‌ها">
  @forelse($users as $user)
    @php($manageable = $access->includes(\App\Services\DashboardUsers::grants($user)))
    <article class="panel user-row">
      <h2><bdi>{{ $user->username }}</bdi></h2>
      <div class="actions">
        @if($manageable && $access->allows('user.edit'))
          <a class="button secondary" href="{{ route('users.edit', $user->id) }}" aria-label="ویرایش {{ $user->username }}">ویرایش</a>
        @endif
        @if($manageable && $access->allows('user.delete'))
          <details class="user-delete">
            <summary aria-label="حذف {{ $user->username }}">حذف</summary>
            <form method="post" action="{{ route('users.destroy', $user->id) }}">
              @csrf
              @method('DELETE')
              <button type="submit" class="danger">حذف قطعی</button>
            </form>
          </details>
        @endif
      </div>
    </article>
  @empty
    <p class="panel muted">هنوز کاربری تعریف نشده است.</p>
  @endforelse
</section>
@endsection
