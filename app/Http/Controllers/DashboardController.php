<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\DashboardAccess;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class DashboardController
{
    public function home(Request $request): Response
    {
        return DashboardAccess::authorized($request)
            ? response()->view('home')
            : response()->view('login');
    }

    public function login(Request $request): Response
    {
        $signature = DashboardAccess::signature();
        if ($signature === null || DashboardAccess::authorized($request)) return redirect()->to(rtrim(route('home'), '/') . '/', 303);
        $username = $request->input('username');
        $password = $request->input('password');
        if (!is_string($username) || !is_string($password) ||
            !hash_equals(config('tapin.dashboard_user'), $username) ||
            !hash_equals(config('tapin.dashboard_password'), $password)) {
            return response()->view('login', ['loginError' => 'نام کاربری یا رمز عبور اشتباه است.'], 401);
        }
        $request->session()->regenerate(true);
        $request->session()->put('dashboard_login', $signature);
        return redirect()->to(rtrim(route('home'), '/') . '/', 303);
    }

    public function logout(Request $request): Response
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->to(rtrim(route('home'), '/') . '/', 303);
    }
}
