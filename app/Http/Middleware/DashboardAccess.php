<?php
declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\AppError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class DashboardAccess
{
    public static function signature(): ?string
    {
        $password = config('tapin.dashboard_password');
        if ($password === '') return null;
        $user = config('tapin.dashboard_user');
        if ($user === '' || strlen($password) < 12) {
            throw new AppError(500, 'برای فعال کردن ورود، نام کاربری و رمز حداقل ۱۲ کاراکتری تنظیم کنید.');
        }
        return hash_hmac('sha256', $user, $password);
    }

    public static function authorized(Request $request): bool
    {
        $signature = self::signature();
        return $signature === null || hash_equals($signature, (string) $request->session()->get('dashboard_login', ''));
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (!self::authorized($request)) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['error' => 'برای ادامه از صفحه اصلی وارد داشبورد شوید.'], 401);
            }
            return redirect()->to(rtrim(route('home'), '/') . '/');
        }
        return $next($request);
    }
}
