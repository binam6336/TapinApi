<?php
declare(strict_types=1);

namespace App\Services;


final class WooCommerceService
{
    public function __construct(private UpstreamClient $client) {}

    public function wooCredentials(array $values): string {
        $site = $values['site'] ?? '';
        $url = parse_url($site);
        // Accept the default HTTPS port, with no user info, query or fragment.
        if (!filter_var($site, FILTER_VALIDATE_URL) || strtolower($url['scheme'] ?? '') !== 'https' ||
            isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment']) ||
            ($url['port'] ?? 443) !== 443 || str_contains($site, '\\')) {
            throw new AppError(400, 'آدرس HTTPS فروشگاه را بدون پورت غیرپیش‌فرض، رمز یا پارامتر وارد کنید.');
        }
        if (empty($values['key']) || empty($values['secret']) || str_contains($values['key'], ':')) {
            throw new AppError(400, 'کلید و رمز ووکامرس را وارد کنید.');
        }
        return rtrim($site, '/');
    }

    private function wooStatusLabels(string $url, string $auth, int $deadline): array {
        try {
            $response = $this->client->upstream($url, $deadline, auth: $auth);
            $rows = json_decode($response['body'], true);
            if ($response['status'] !== 200 || !is_array($rows)) return [];
            $labels = [];
            foreach ($rows as $row) {
                if (is_string($row['slug'] ?? null) && is_string($row['name'] ?? null)) {
                    $labels[$row['slug']] = $row['name'];
                }
            }
            return $labels;
        } catch (AppError) {
            return [];
        }
    }

    private function wooOrderStatuses(string $root, string $auth, int $deadline, bool $includeLabels = true): array {
        $labels = [];
        if ($includeLabels) {
            $labels = $this->wooStatusLabels($root . '/tapin/order-statuses', $auth, $deadline);
        }
        if (!$labels) {
            $response = $this->client->upstream($root . '/orders', $deadline, 'OPTIONS', $auth);
            $data = json_decode($response['body'], true);
            $slugs = $data['schema']['properties']['status']['enum'] ?? [];
            if (!$slugs && !$includeLabels) {
                $labels = $this->wooStatusLabels($root . '/tapin/order-statuses', $auth, $deadline);
            }
            if (!$labels && ($includeLabels || !$slugs)) {
                $labels = $this->wooStatusLabels($root . '/reports/orders/totals?_fields=slug,name', $auth, $deadline);
            }
        }
        $result = [];
        foreach (($slugs ?? []) ?: array_keys($labels) as $slug) {
            if (is_string($slug) && $slug !== 'any') $result[] = ['slug' => $slug, 'name' => $labels[$slug] ?? $slug];
        }
        if (!$result) throw new AppError(502, 'وضعیت‌های سفارش از ووکامرس دریافت نشد. دسترسی خواندن کلید و مسیر REST را بررسی کنید.');
        return $result;
    }

    private function wooOrderInteger(mixed $value, string $label, int $max = 2147483647): int {
        if (!is_int($value) || $value < 1 || $value > $max) {
            throw new AppError(400, $label . ' نامعتبر است.');
        }
        return $value;
    }

    private function wooOrderProducts(string $root, string $auth, int $deadline, object $input, bool $variations): array {
        $page = $this->wooOrderInteger($input->page ?? 1, 'شماره صفحه');
        $pageSize = 30;
        $path = '/products';
        if ($variations) {
            $productId = $this->wooOrderInteger($input->productId ?? null, 'شناسه محصول');
            $path .= '/' . $productId . '/variations';
        }
        $fields = $variations ? 'id,name,price,weight,attributes' : 'id,name,price,weight,type,variations';
        $query = http_build_query(['per_page' => $pageSize, 'page' => $page, '_fields' => $fields]);
        $response = $this->client->upstream($root . $path . '?' . $query, $deadline, auth: $auth);
        $data = json_decode($response['body'], false);
        if ($page > 1 && $response['status'] === 400 &&
            in_array($data->code ?? null, ['rest_post_invalid_page_number', 'woocommerce_rest_invalid_page_number'], true)) {
            return ['items' => [], 'hasMore' => false];
        }
        if ($response['status'] === 401 || $response['status'] === 403) {
            throw new AppError(403, 'کلید ووکامرس مجوز خواندن محصولات را ندارد.');
        }
        if ($response['status'] !== 200 || !is_array($data)) {
            throw new AppError(502, 'فهرست محصولات از ووکامرس دریافت نشد. HTTP ' . $response['status']);
        }
        $items = [];
        foreach ($data as $entry) {
            if (!is_int($entry->id ?? null) || $entry->id < 1) continue;
            $name = trim((string) ($entry->name ?? ''));
            if ($variations && is_array($entry->attributes ?? null)) {
                $attributes = [];
                foreach ($entry->attributes as $attribute) {
                    if (!empty($attribute->option)) $attributes[] = $attribute->option;
                }
                if ($attributes) $name = implode(' / ', $attributes);
            }
            $items[] = [
                'id' => $entry->id,
                'name' => $name,
                'price' => (string) ($entry->price ?? ''),
                'weight' => (string) ($entry->weight ?? ''),
                'hasVariations' => !$variations && (($entry->type ?? '') === 'variable' || !empty($entry->variations)),
            ];
        }
        return ['items' => $items, 'hasMore' => count($data) === $pageSize];
    }

    public function wooOrderAction(array $values, object $input, string $action, int $timeout): array {
        $site = $this->wooCredentials($values);
        $root = $site . '/wp-json/wc/v3';
        $auth = 'Basic ' . base64_encode($values['key'] . ':' . $values['secret']);
        $deadline = hrtime(true) + $timeout * 1_000_000_000;
        $host = parse_url($site, PHP_URL_HOST);
        if ($action === 'order-options') return ['host' => $host, 'statuses' => $this->wooOrderStatuses($root, $auth, $deadline)];
        if ($action === 'order-products' || $action === 'order-variations') {
            return $this->wooOrderProducts($root, $auth, $deadline, $input, $action === 'order-variations');
        }

        if ($action === 'create-status') {
            $slug = is_string($input->slug ?? null) ? trim($input->slug) : '';
            $name = is_string($input->name ?? null) ? trim($input->name) : '';
            if (!preg_match('/^[a-z][a-z0-9-]{0,16}$/D', $slug) || str_starts_with($slug, 'wc-') ||
                !preg_match('/^.{1,80}$/uD', $name)) {
                throw new AppError(400, 'عنوان وضعیت و شناسه لاتین حداکثر ۱۷ کاراکتری را بررسی کنید.');
            }
            $response = $this->client->upstream($root . '/tapin/order-statuses', $deadline, 'POST', $auth,
                json_encode(['slug' => $slug, 'name' => $name], JSON_THROW_ON_ERROR));
            $data = json_decode($response['body'], true);
            if ($response['status'] === 404) {
                throw new AppError(422, 'برای ساخت وضعیت، افزونه Tapin Order Statuses را روی همین وردپرس نصب و فعال کنید.');
            }
            if ($response['status'] === 409) throw new AppError(409, 'این وضعیت از قبل وجود دارد. فهرست را دوباره دریافت کنید.');
            if ($response['status'] === 401 || $response['status'] === 403) {
                throw new AppError(403, 'ساخت وضعیت به کلید نوشتن و دسترسی مدیریت ووکامرس نیاز دارد.');
            }
            if ($response['status'] !== 201 || !is_string($data['slug'] ?? null)) {
                throw new AppError(502, 'ساخت وضعیت تأیید نشد. فهرست وضعیت‌ها را دوباره دریافت کنید.');
            }
            return ['slug' => $data['slug'], 'name' => $data['name'] ?? $name, 'host' => $host];
        }

        $count = $this->wooOrderInteger($input->count ?? null, 'تعداد سفارش (۱ تا ۲۰)', 20);
        $product = $this->wooOrderInteger($input->productId ?? null, 'شناسه محصول');
        $quantity = $this->wooOrderInteger($input->quantity ?? null, 'تعداد محصول در هر سفارش');
        $line = ['product_id' => $product, 'quantity' => $quantity];
        if (isset($input->variationId)) $line['variation_id'] = $this->wooOrderInteger($input->variationId, 'شناسه تنوع');
        $status = $input->status ?? null;
        if (!is_string($status) || $status === '') throw new AppError(400, 'وضعیت سفارش را انتخاب کنید.');
        $billing = [];
        foreach (['first_name', 'last_name', 'email', 'phone', 'address_1', 'city', 'postcode', 'country'] as $field) {
            $value = $input->billing->$field ?? '';
            if (!is_string($value) || !preg_match('/^.{0,200}$/uD', $value)) {
                throw new AppError(400, 'یکی از فیلدهای مشتری نامعتبر است.');
            }
            if (trim($value) !== '') $billing[$field] = trim($value);
        }
        if (!empty($billing['email']) && !filter_var($billing['email'], FILTER_VALIDATE_EMAIL)) {
            throw new AppError(400, 'ایمیل مشتری نامعتبر است.');
        }
        if (!empty($billing['country'])) {
            $billing['country'] = strtoupper($billing['country']);
            if (!preg_match('/^[A-Z]{2}$/D', $billing['country'])) throw new AppError(400, 'کد کشور باید دو حرف لاتین باشد.');
        }
        $statuses = $this->wooOrderStatuses($root, $auth, $deadline, false);
        if (!in_array($status, array_column($statuses, 'slug'), true)) {
            throw new AppError(400, 'این وضعیت در فروشگاه موجود نیست. فهرست را دوباره دریافت کنید.');
        }
        $order = ['status' => $status, 'line_items' => [$line]];
        if ($billing) $order['billing'] = $billing;
        try {
            $response = $this->client->upstream($root . '/orders/batch', $deadline, 'POST', $auth,
                json_encode(['create' => array_fill(0, $count, $order)], JSON_THROW_ON_ERROR));
        } catch (AppError $error) {
            throw new AppError($error->getCode(), $error->getMessage() . ' قبل از ارسال دوباره، سفارش‌های فروشگاه را بررسی کنید.');
        }
        $data = json_decode($response['body'], true);
        if ($response['status'] === 401 || $response['status'] === 403) {
            throw new AppError(403, 'این اتصال مجوز ثبت سفارش ندارد. دسترسی نوشتن کلید را بررسی کنید.');
        }
        if ($response['status'] < 200 || $response['status'] >= 300 || !is_array($data['create'] ?? null)) {
            throw new AppError(502, 'نتیجه ثبت از فروشگاه قابل تأیید نیست. قبل از ارسال دوباره، سفارش‌های فروشگاه را بررسی کنید.');
        }
        $orders = [];
        for ($index = 0; $index < $count; $index++) {
            $entry = $data['create'][$index] ?? [];
            $orders[] = [
                'id' => $entry['id'] ?? null,
                'status' => $entry['status'] ?? null,
                'error' => $entry['error']['message'] ?? (isset($entry['id']) ? null : 'نتیجه این سفارش تأیید نشد.'),
            ];
        }
        return ['host' => $host, 'orders' => $orders];
    }

    private function responseError(string $message, array $response, array $values, string $auth): AppError
    {
        $body = str_replace([$auth, substr($auth, 6), $values['key'], $values['secret']], '[redacted]', $response['body']);
        return new AppError(502, $message, ['status' => $response['status'], 'body' => $body]);
    }

    public function woo(array $values, object $input, bool $details, int $timeout): array {
        $deadline = hrtime(true) + $timeout * 1_000_000_000;
        $site = $this->wooCredentials($values);
        $auth = 'Basic ' . base64_encode($values['key'] . ':' . $values['secret']);
        $root = $site . '/wp-json/wc/v3';
        if ($details) {
            $query = http_build_query(['_fields' => 'environment.version,environment.wp_version,environment.php_version,environment.wp_memory_limit,security.secure_connection']);
            $response = $this->client->upstream($root . '/system_status?' . $query, $deadline, auth: $auth);
            $data = json_decode($response['body'], true);
            $env = $data['environment'] ?? null;
            if ($response['status'] !== 200 || !is_array($env)) {
                throw $this->responseError('جزئیات سیستم در دسترس نیست. دسترسی کاربر به وضعیت ووکامرس را بررسی کنید. HTTP ' . $response['status'], $response, $values, $auth);
            }
            return array_intersect_key($env, array_flip(['version', 'wp_version', 'php_version', 'wp_memory_limit'])) +
                ['https' => $data['security']['secure_connection'] ?? null];
        }
        $limit = filter_var($input->limit ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if ($limit === false) throw new AppError(400, 'تعداد سفارش باید بین ۱ تا ۱۰۰ باشد.');
        $endpoint = $root . '/orders';
        $response = $this->client->upstream($endpoint . '?per_page=' . $limit, $deadline, auth: $auth);
        $status = $response['status'];
        if ($status !== 200) {
            throw $this->responseError(match ($status) {
                401 => 'کلید یا رمز را بررسی کنید. کلید باید دسترسی خواندن داشته باشد.',
                403 => 'فروشگاه اجازه مشاهده سفارش‌ها را نداد.',
                404 => 'مسیر سفارش‌ها پیدا نشد. آدرس نصب ووکامرس را بررسی کنید.',
                default => 'خطای فروشگاه. HTTP ' . $status,
            }, $response, $values, $auth);
        }
        $orders = json_decode($response['body']);
        if (!is_array($orders)) throw $this->responseError('پاسخ فروشگاه شامل فهرست سفارش‌ها نیست.', $response, $values, $auth);
        $orders = array_map(function ($order) use ($response, $values, $auth): array {
            if (!isset($order->id)) throw $this->responseError('پاسخ فروشگاه شامل فهرست سفارش‌ها نیست.', $response, $values, $auth);
            $billing = $order->billing ?? null;
            $shipping = $order->shipping ?? null;
            $address = static function ($data): string {
                return implode('، ', array_filter([
                    $data->company ?? '', $data->address_1 ?? '', $data->address_2 ?? '', $data->city ?? '',
                    $data->state ?? '', $data->postcode ?? '', $data->country ?? '',
                ], static fn ($value) => $value !== ''));
            };
            return [
                'number' => $order->number ?? $order->id, 'status' => $order->status ?? null,
                'total' => $order->total ?? null, 'currency' => $order->currency ?? null,
                'date' => $order->date_created ?? null, 'payment' => $order->payment_method_title ?? null,
                'name' => trim(($billing->first_name ?? '') . ' ' . ($billing->last_name ?? '')),
                'email' => $billing->email ?? null, 'phone' => $billing->phone ?? null,
                'billing_address' => $address($billing),
                'billing_city' => $billing->city ?? null, 'billing_state' => $billing->state ?? null,
                'shipping_name' => trim(($shipping->first_name ?? '') . ' ' . ($shipping->last_name ?? '')),
                'shipping_address' => $address($shipping),
                'shipping_city' => $shipping->city ?? null, 'shipping_state' => $shipping->state ?? null,
                'shipping_method' => implode('، ', array_column((array) ($order->shipping_lines ?? []), 'method_title')),
                'discount_total' => $order->discount_total ?? null, 'shipping_total' => $order->shipping_total ?? null,
                'total_tax' => $order->total_tax ?? null, 'customer_note' => $order->customer_note ?? null,
                'items' => array_map(static fn ($item) => array_intersect_key((array) $item,
                    array_flip(['name','sku','product_id','variation_id','quantity','subtotal','total','total_tax'])),
                    array_values((array) ($order->line_items ?? []))),
            ];
        }, $orders);
        $scope = 'unknown';
        try {
            $probe = $this->client->upstream($endpoint . '/batch', $deadline, 'POST', $auth, '{"create":[],"update":[],"delete":[]}');
            $data = json_decode($probe['body']);
            if ($probe['status'] === 200 && $data === []) $scope = 'write';
            $message = strtr((string) ($data->message ?? ''), ['ي' => 'ی', 'ك' => 'ک']);
            if ($probe['status'] === 401 && ($data->code ?? '') === 'woocommerce_rest_authentication_error' &&
                (preg_match('/does not have write permissions/i', $message) ||
                    (preg_match('/نوشتن|نوشتاری|نگارش/u', $message) && preg_match('/ندارد|نیست|ندارید/u', $message)))) {
                $scope = 'read';
            }
        } catch (AppError) {
            // Preserve the orders when the optional permission probe fails.
        }
        return ['scope' => $scope, 'host' => parse_url($site, PHP_URL_HOST), 'orders' => $orders];
    }
}
