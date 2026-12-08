@extends('layouts.dashboard', ['section' => 'users', 'title' => $user ? 'ویرایش کاربر' : 'افزودن کاربر'])
@section('content')
<header class="hero service-hero">
  <div class="hero-copy"><h1>{{ $user ? 'ویرایش کاربر' : 'افزودن کاربر' }}</h1></div>
  <a class="button secondary" href="{{ route('users.index') }}">بازگشت به کاربران</a>
</header>

<form class="panel user-form" method="post" action="{{ $user ? route('users.update', $user->id) : route('users.store') }}">
  @csrf
  @if($user) @method('PUT') @endif
  @if($errors->any())
    <ul class="status error" role="alert">
      @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
    </ul>
  @endif
  @php($username = old('username', $user?->username ?? ''))
  <div class="fields">
    <label>نام کاربری
      <input type="text" name="username" value="{{ is_string($username) ? $username : '' }}" dir="ltr" autocomplete="off" maxlength="64" required>
    </label>
    <label>رمز عبور
      <input type="password" name="password" dir="ltr" autocomplete="new-password" maxlength="72" @required(!$user)>
      @if($user)<small class="muted">برای حفظ رمز فعلی، این فیلد را خالی بگذارید.</small>@endif
    </label>
  </div>
  <h2>دسترسی‌ها</h2>
  @php($selected = session()->hasOldInput('username') ? (array) old('permissions', []) : $grants)
  <div class="permission-grid">
    @foreach($groups as $label => $options)
      @php($visible = array_filter($options, fn ($permission) => $access->allows($permission), ARRAY_FILTER_USE_KEY))
      @if($visible)
        <fieldset>
          <legend>{{ $label }}</legend>
          @foreach($visible as $permission => $caption)
            <label><input type="checkbox" name="permissions[]" value="{{ $permission }}" @checked(in_array($permission, $selected, true))>{{ $caption }}</label>
          @endforeach
        </fieldset>
      @endif
    @endforeach
  </div>
  <div class="actions"><button type="submit" class="primary">{{ $user ? 'ذخیره تغییرات' : 'ایجاد کاربر' }}</button></div>
</form>
@endsection
