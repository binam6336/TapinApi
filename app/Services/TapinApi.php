<?php
declare(strict_types=1);

namespace App\Services;

use App\Http\Middleware\DashboardAccess;
use Illuminate\Http\Request;
use PDOException;

final class TapinApi
{
    private const FIELDS = [
        'post' => ['auth', 'shop_id', 'order_id', 'order_uuid', 'task_id'],
        'tipax' => ['auth', 'shop_id', 'order_uuid', 'hash'],
        'rail' => ['auth', 'shop_id', 'order_uuid', 'hash'],
        'woo' => ['site', 'key', 'secret'],
        'mixin' => ['site', 'token'],
    ];

    public function __construct(
        private ConnectionStore $store,
        private CredentialCipher $cipher,
        private ApiInput $input,
        private ShippingService $shipping,
        private WooCommerceService $woo,
        private MixinService $mixin,
    ) {}

    public function api(Request $request, string $method, string $service, string $action): mixed {
        DashboardAccess::requirePermission($request, "view.$service");
        $key = CredentialCipher::configuredKey();
        if ($action === 'drafts') {
            if (in_array($service, ['woo', 'mixin'], true)) throw new AppError(404, 'مسیر پیدا نشد.');
            $input = $method === 'GET' ? (object) ['operation' => 'load'] : $this->input->read($request);
            if (($input->operation ?? 'save') !== 'load') {
                DashboardAccess::requirePermission($request, "connection.$service.edit");
            }
            return $this->store->requestDrafts($input, $service, $key);
        }
        if ($action === 'profiles' && $method === 'GET') {
            return $this->store->orderedProfiles($this->store->pdo(), $service);
        }
        if ($method !== 'POST') throw new AppError(405, 'روش درخواست نامعتبر است.');
        $wooReads = ['order-options', 'order-products', 'order-variations'];
        $wooWrites = ['create-orders', 'create-status'];
        $wooOnly = array_merge(['details'], $wooReads, $wooWrites);
        if ($service !== 'woo' && !($service === 'mixin' && $action === 'create-orders') && in_array($action, $wooOnly, true)) throw new AppError(404, 'مسیر پیدا نشد.');
        if ($action === 'order-detail' && $service !== 'mixin') throw new AppError(404, 'مسیر پیدا نشد.');
        $input = $this->input->read($request);
        $permission = match ($action) {
            'profile-order', 'profile-details' => "connection.$service.edit",
            'remove' => "connection.$service.delete",
            'profiles' => "connection.$service.".(isset($input->profileId) ? 'edit' : 'create'),
            default => null,
        };
        if ($permission !== null) DashboardAccess::requirePermission($request, $permission);
        if ($action === 'profile-order') return $this->store->saveProfileOrder($this->store->pdo(), $service, $input->ids ?? null);
        $id = $input->profileId ?? null;
        if (($id !== null || in_array($action, ['remove', 'profile-details'], true)) && (!is_int($id) || $id <= 0)) {
            throw new AppError(400, 'شناسه اتصال نامعتبر است.');
        }
        $db = $id !== null || $action === 'profiles' ? $this->store->pdo() : null;
        if ($action === 'remove') {
            if (!$this->store->query($db, 'DELETE FROM profiles WHERE service = ? AND id = ?', [$service, $id])->rowCount()) {
                throw new AppError(404, 'اتصال ذخیره‌شده پیدا نشد.');
            }
            return ['ok' => true];
        }
        $values = [];
        $previous = null;
        if ($id !== null) {
            $row = $this->store->profile($db, $service, $id);
            $previous = $row['data'];
            $values = $this->cipher->unseal($previous, $key);
            if ($action === 'profile-details') {
                $visibleFields = array_diff(self::FIELDS[$service], ['auth', 'key', 'secret', 'hash', 'token']);
                return ['name' => $row['name'], 'values' => (object) array_intersect_key($values, array_flip($visibleFields))];
            }
        }
        if ($id === null || $action === 'profiles') {
            foreach (self::FIELDS[$service] as $field) {
                $value = $input->values->$field ?? null;
                if ($value === null) continue;
                if (!is_string($value) || strlen($value) > 4096 || strpbrk($value, "\r\n\0") !== false) {
                    throw new AppError(400, 'مقدار یکی از فیلدهای اتصال نامعتبر است.');
                }
                $values[$field] = trim($value);
            }
        }
        if ($action === 'profiles') {
            $name = is_string($input->name ?? null) ? trim($input->name) : '';
            if ($name === '' || !preg_match('/^.{1,80}$/usD', $name)) {
                throw new AppError(400, 'نام اتصال باید بین ۱ تا ۸۰ کاراکتر باشد.');
            }
            if ($service === 'woo') $values['site'] = $this->woo->wooCredentials($values);
            if ($service === 'mixin') $values['site'] = $this->mixin->credentials($values);
            $data = $this->cipher->seal($values, $key);
            try {
                if ($id !== null) {
                    $result = $this->store->query($db, 'UPDATE profiles SET name = ?, data = ? WHERE service = ? AND id = ? AND data = ?',
                        [$name, $data, $service, $id, $previous]);
                    if (!$result->rowCount()) throw new AppError(409, 'اتصال تغییر کرده یا حذف شده است. دوباره آن را انتخاب کنید.');
                } else {
                    $this->store->query($db, 'INSERT INTO profiles (service, name, data) VALUES (?, ?, ?)', [$service, $name, $data]);
                    $id = (int) $db->lastInsertId();
                }
            } catch (PDOException $error) {
                if (($error->errorInfo[1] ?? null) === 1062) throw new AppError(409, 'این نام قبلاً استفاده شده است.');
                throw $error;
            }
            return ['id' => $id, 'name' => $name];
        }
        $timeout = $input->timeout ?? (in_array($action, $wooReads, true) ? 60 : 18);
        if (!is_int($timeout) || $timeout < 1 || $timeout > 60) {
            throw new AppError(400, 'زمان انتظار باید یک عدد صحیح بین ۱ و ۶۰ ثانیه باشد.');
        }
        if ($service === 'mixin') return $this->mixin->orders($values, $input, $action, $timeout);
        if (in_array($action, $wooReads, true) || in_array($action, $wooWrites, true)) {
            return $this->woo->wooOrderAction($values, $input, $action, $timeout);
        }
        if ($service === 'woo') return $this->woo->woo($values, $input, $action === 'details', $timeout);
        $result = $this->shipping->shipping($service, $values, $input, $timeout);
        if ($id !== null) $result['captured'] = (object) [];
        return $result;
    }
}
