<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#11151a">
  <title>ورود | داشبورد تاپین</title>
  <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
  <link rel="stylesheet" href="{{ asset('style.css') }}?v=2">
</head>
<body class="login-page">
  <main class="login-card panel">
    <div class="brand"><img class="brand-mark" src="{{ asset('favicon.svg') }}" alt=""><span>تاپین<span class="brand-caption">میز کار عملیات</span></span></div>
    <h1>ورود به داشبورد</h1>
    @isset($loginError)
      <p class="status error" role="alert">{{ $loginError }}</p>
    @endisset
    <form action="{{ rtrim(route('home'), '/') . '/' }}" method="post">
      @csrf
      <label>نام کاربری<input type="text" name="username" dir="ltr" autocomplete="username" required></label>
      <label>رمز عبور<input type="password" name="password" dir="ltr" autocomplete="current-password" required></label>
      <button type="submit" class="primary">ورود</button>
    </form>
  </main>
</body>
</html>
