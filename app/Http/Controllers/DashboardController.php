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
        return DashboardAccess::permissions($request) !== null
            ? response()->view('home')
            : response()->view('login');
    }

    public function login(Request $request): Response
    {
        if (DashboardAccess::permissions($request) !== null) return redirect()->to(rtrim(route('home'), '/') . '/', 303);
        $username = $request->input('username');
        $password = $request->input('password');
        if (!is_string($username) || !is_string($password) || !DashboardAccess::signIn($request, $username, $password)) {
            return response()->view('login', ['loginError' => 'نام کاربری یا رمز عبور اشتباه است.'], 401);
        }
        return redirect()->to(rtrim(route('home'), '/') . '/', 303);
    }

    public function logout(Request $request): Response
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->to(rtrim(route('home'), '/') . '/', 303);
    }
}
