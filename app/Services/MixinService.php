<?php
declare(strict_types=1);

namespace App\Services;

final class MixinService
{
    public function __construct(private UpstreamClient $client) {}

    public function credentials(array $values): string
    {
        $site = $values['site'] ?? '';
        $url = parse_url($site);
        if (!filter_var($site, FILTER_VALIDATE_URL) || strtolower($url['scheme'] ?? '') !== 'https'
            || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment'])
            || ($url['port'] ?? 443) !== 443 || str_contains($site, '\\')) {
            throw new AppError(400, 'آدرس HTTPS فروشگاه میکسین را وارد کنید.');
        }
        if (!preg_match('/\A[^\s\x00-\x1f\x7f]+\z/', $values['token'] ?? '')) {
            throw new AppError(400, 'توکن میکسین را وارد کنید.');
        }
        return rtrim($site, '/');
    }

    public function orders(array $values, object $input, string $action, int $timeout): array
    {
        $url = $this->credentials($values) . '/api/v4/orders/';
        $method = 'GET';
        $body = null;

        if ($action === 'run') {
            $page = $input->page ?? 1;
            if (!is_int($page) || $page < 1) throw new AppError(400, 'شماره صفحه نامعتبر است.');
            $url .= '?' . http_build_query(['page'=>$page, 'page_size'=>50, 'ordering'=>'-id']);
        } elseif ($action === 'order-detail') {
            $id = $input->orderId ?? null;
            if (!is_int($id) || $id < 1) throw new AppError(400, 'شناسه سفارش نامعتبر است.');
            $url .= $id . '/';
        } elseif ($action === 'create-orders') {
            if (!is_object($input->order ?? null)) throw new AppError(400, 'اطلاعات سفارش را وارد کنید.');
            $method = 'POST';
            $body = json_encode($input->order, JSON_THROW_ON_ERROR);
        } else {
            throw new AppError(404, 'مسیر میکسین پیدا نشد.');
        }

        $token = $values['token'];
        $response = $this->client->upstream($url, hrtime(true) + $timeout * 1_000_000_000, $method,
            'Api-Key ' . $token, $body);
        $data = json_decode($response['body'], true);
        $valid = is_array($data) && match ($action) {
            'run' => is_array($data['data'] ?? null) && array_is_list($data['data']) && is_array($data['pagination'] ?? null),
            'order-detail' => is_array($data['header'] ?? null),
            'create-orders' => is_int($data['data']['id'] ?? null),
        };
        if ($response['status'] < 200 || $response['status'] >= 300 || !$valid) {
            $safeBody = str_replace($token, '[redacted]', $response['body']);
            throw new AppError(502, 'پاسخ میکسین عملیات را تأیید نکرد. HTTP ' . $response['status'],
                ['status'=>$response['status'], 'body'=>$safeBody]);
        }

        return $data;
    }
}
