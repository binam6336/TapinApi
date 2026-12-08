<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\DashboardAccess;
use App\Services\DashboardPermissions;
use App\Services\DashboardUsers;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class DashboardUsersController
{
    public function __construct(private DashboardUsers $users)
    {
    }

    public function index(Request $request): View
    {
        $access = DashboardAccess::permissions($request);
        $users = $this->users->query()->select(['id', 'username', 'permissions'])->orderBy('username')->get();
        return view('users.index', compact('access', 'users'));
    }

    public function create(Request $request): View
    {
        return $this->form($request);
    }

    public function edit(Request $request, int $id): View
    {
        return $this->form($request, $this->target($request, $this->users->query()->where('id', $id)->first()));
    }

    public function store(Request $request): RedirectResponse
    {
        $values = $this->fields($request, true);
        $this->save(fn () => $this->users->query()->insert($values));
        return redirect()->route('users.index')->with('users_status', 'کاربر ایجاد شد.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $query = $this->users->query()->where('id', $id);
        $this->save(function () use ($request, $query): void {
            DB::transaction(function () use ($request, $query): void {
                $this->target($request, (clone $query)->lockForUpdate()->first());
                $query->update($this->fields($request, false));
            });
        });
        return redirect()->route('users.index')->with('users_status', 'کاربر به‌روزرسانی شد.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $query = $this->users->query()->where('id', $id);
        DB::transaction(function () use ($request, $query): void {
            $this->target($request, (clone $query)->lockForUpdate()->first());
            $query->delete();
        });
        return redirect()->route('users.index')->with('users_status', 'کاربر حذف شد.');
    }

    private function form(Request $request, ?object $user = null): View
    {
        $access = DashboardAccess::permissions($request);
        $groups = DashboardPermissions::groups();
        $grants = $user ? DashboardUsers::grants($user) : [];
        return view('users.form', compact('access', 'groups', 'user', 'grants'));
    }

    private function target(Request $request, ?object $user): object
    {
        abort_if(!$user, 404);
        abort_unless(DashboardAccess::permissions($request)->includes(DashboardUsers::grants($user)), 403,
            'به تغییر این کاربر دسترسی ندارید.');
        return $user;
    }

    private function fields(Request $request, bool $new): array
    {
        $allowed = array_keys(array_merge(...array_values(DashboardPermissions::groups())));
        $data = $request->validate([
            'username' => ['required','string','regex:/\A[a-z0-9_.-]{1,64}\z/i'],
            'password' => [($new ? 'required' : 'nullable'), 'string', static function ($attribute, $value, $fail): void {
                if (is_string($value) && (strlen($value) > 72 || str_contains($value, "\0"))) {
                    $fail('رمز باید حداکثر ۷۲ بایت باشد.');
                }
            }],
            'permissions' => ['sometimes','array','list','max:'.count($allowed)],
            'permissions.*' => ['required','string','distinct:strict', Rule::in($allowed)],
        ], [
            'username.required'=>'نام کاربری را وارد کنید.',
            'username.regex'=>'نام کاربری باید ۱ تا ۶۴ کاراکتر انگلیسی، عدد، نقطه، خط تیره یا زیرخط باشد.',
            'password.required'=>'رمز عبور را وارد کنید.',
            'permissions.*.in'=>'یکی از دسترسی‌ها نامعتبر است.',
        ]);
        $username = strtolower($data['username']);
        if (strcasecmp($username, DashboardAccess::creator()) === 0) {
            throw ValidationException::withMessages(['username'=>'نام کاربری Creator رزرو شده است.']);
        }
        $permissions = $data['permissions'] ?? [];
        abort_unless(DashboardAccess::permissions($request)->includes($permissions), 403,
            'تنها می‌توانید دسترسی‌های خودتان را واگذار کنید.');
        $fields = ['username'=>$username, 'permissions'=>json_encode($permissions, JSON_THROW_ON_ERROR)];
        if (($data['password'] ?? '') !== '') $fields['password_hash'] = password_hash($data['password'], PASSWORD_BCRYPT);
        return $fields;
    }

    private function save(callable $write): void
    {
        try {
            $write();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['username'=>'این نام کاربری قبلاً استفاده شده است.']);
        }
    }
}
