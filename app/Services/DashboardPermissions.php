<?php
declare(strict_types=1);

namespace App\Services;

final class DashboardPermissions
{
    private const SHIPPING = ['post', 'tipax', 'rail'];
    private const SERVICES = ['post'=>'پست', 'tipax'=>'تیپاکس', 'rail'=>'قطاربار', 'woo'=>'ووکامرس', 'mixin'=>'میکسین'];

    public function __construct(private array $granted = [], private bool $full = false)
    {
    }

    public static function groups(): array
    {
        $groups = [];
        foreach (self::SERVICES as $service => $label) {
            $groups[$label] = [
                "view.$service" => 'مشاهده و اجرای تست',
                "connection.$service.create" => 'افزودن اتصال',
                "connection.$service.edit" => 'ویرایش اتصال‌ها',
                "connection.$service.delete" => 'حذف اتصال',
            ];
        }
        $groups['گزارش‌گیری مالی'] = ['view.financial' => 'مشاهده و محاسبه گزارش'];
        $groups['بررسی کسر کیف پول'] = ['view.wallet' => 'بررسی کسر کیف پول (با دسترسی پست)'];
        $groups['کاربران'] = ['user.create'=>'تعریف کاربر', 'user.edit'=>'ویرایش کاربر', 'user.delete'=>'حذف کاربر'];
        return $groups;
    }

    public function allows(string $permission): bool
    {
        return match ($permission) {
            'postal' => (bool) array_filter(self::SHIPPING, fn ($service) => $this->allows('view.'.$service)),
            'wallet' => $this->allows('view.wallet') && $this->allows('view.post'),
            'settings' => $this->allows('postal') || $this->allows('view.woo') || $this->allows('view.mixin') || $this->allows('users'),
            'users' => $this->allows('user.create') || $this->allows('user.edit') || $this->allows('user.delete'),
            default => $this->full || in_array($permission, $this->granted, true),
        };
    }

    public function includes(array $permissions): bool
    {
        return $this->full || !array_diff($permissions, $this->granted);
    }

    public function tester(): array
    {
        $services = [];
        foreach (array_keys(self::SERVICES) as $service) {
            if (!$this->allows("view.$service")) continue;
            $services[$service] = [
                'create' => $this->allows("connection.$service.create"),
                'edit' => $this->allows("connection.$service.edit"),
                'delete' => $this->allows("connection.$service.delete"),
            ];
        }
        return $services;
    }
}
