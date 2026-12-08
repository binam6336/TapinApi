<?php
declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\AppError;
use App\Services\DashboardPermissions;
use App\Services\DashboardUsers;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class DashboardAccess
{
    public static function creator(): string
    {
        return (string) (config('tapin.creator_user') ?? config('tapin.dashboard_user'));
    }

    public static function password(): string
    {
        return (string) (config('tapin.creator_password') ?? config('tapin.dashboard_password'));
    }

    private static function signature(): string
    {
        return hash_hmac('sha256', self::creator(), self::password());
    }

    public static function signIn(Request $request, string $username, string $password): bool
    {
        $creator = self::creator();
        if (strcasecmp($creator, $username) === 0) {
            if ($creator === '' || !hash_equals($creator, $username) || !hash_equals(self::password(), $password)) return false;
            $request->session()->regenerate(true);
            $request->session()->forget('dashboard_member');
            $request->session()->put('dashboard_login', self::signature());
            return true;
        }

        if (!preg_match('/\A[a-z0-9_.-]{1,64}\z/i', $username) || strlen($password) > 72 || str_contains($password, "\0")) return false;
        $user = app(DashboardUsers::class)->query()->where('username', strtolower($username))->first();
        if (!$user || !password_verify($password, $user->password_hash)) return false;

        $request->session()->regenerate(true);
        $request->session()->forget('dashboard_login');
        $request->session()->put('dashboard_member', [
            'id' => (int) $user->id,
            'signature' => hash('sha256', $user->password_hash),
        ]);
        return true;
    }

    public static function permissions(Request $request): ?DashboardPermissions
    {
        if (!$request->attributes->has(self::class)) {
            $request->attributes->set(self::class, self::resolve($request));
        }
        return $request->attributes->get(self::class);
    }

    private static function resolve(Request $request): ?DashboardPermissions
    {
        if (self::password() === '') return new DashboardPermissions(full: true);
        if (self::creator() === '') {
            throw new AppError(500, 'برای فعال کردن ورود، نام کاربری Creator را تنظیم کنید.');
        }
        if (hash_equals(self::signature(), (string) $request->session()->get('dashboard_login', ''))) {
            return new DashboardPermissions(full: true);
        }

        $session = $request->session()->get('dashboard_member');
        if (!is_int($session['id'] ?? null) || !is_string($session['signature'] ?? null)) return null;
        $user = app(DashboardUsers::class)->query()->where('id', $session['id'])->first();
        if (!$user || !hash_equals(hash('sha256', $user->password_hash), $session['signature'])
            || strcasecmp(self::creator(), $user->username) === 0) {
            $request->session()->forget('dashboard_member');
            return null;
        }
        return new DashboardPermissions(DashboardUsers::grants($user));
    }

    public static function requirePermission(Request $request, string $permission): void
    {
        if (!self::permissions($request)?->allows($permission)) {
            throw new AppError(403, 'به این عملیات دسترسی ندارید.');
        }
    }

    public function handle(Request $request, Closure $next, ?string $permission = null): Response
    {
        $access = self::permissions($request);
        if ($access === null) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['error' => 'برای ادامه از صفحه اصلی وارد داشبورد شوید.'], 401);
            }
            return redirect()->to(rtrim(route('home'), '/') . '/');
        }
        if ($permission !== null && !$access->allows($permission)) {
            if ($request->expectsJson()) return response()->json(['error' => 'به این بخش دسترسی ندارید.'], 403);
            abort(403, 'به این بخش دسترسی ندارید.');
        }
        return $next($request);
    }
}
