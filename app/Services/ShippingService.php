<?php
declare(strict_types=1);

namespace App\Services;

use JsonException;

final class ShippingService
{
    public function __construct(private UpstreamClient $client, private ShippingCatalog $catalog) {}

    private function replaceBody(mixed $value, array $values, bool $numeric): mixed {
        if (is_array($value) || is_object($value)) {
            foreach ($value as $name => $item) {
                $replacement = $this->replaceBody($item, $values, $numeric);
                if (is_array($value)) $value[$name] = $replacement;
                else $value->$name = $replacement;
            }
            return $value;
        }
        if (!is_string($value)) return $value;
        $substitute = static fn(array $match): string => $match[1] === 'auth' ? '' : ($values[$match[1]] ?? '');
        if ($numeric && preg_match('/^\{\{(\w+)\}\}$/D', $value, $match)) {
            $replacement = $substitute($match);
            if (preg_match('/^-?(0|[1-9]\d*)$/D', $replacement) && abs((float) $replacement) <= 9007199254740991) {
                return (int) $replacement;
            }
        }
        return preg_replace_callback('/\{\{(\w+)\}\}/', $substitute, $value);
    }

    private function paymanPayload(mixed $input): array {
        if (!is_object($input)) throw new AppError(400, 'بدنه درخواست زرین‌پال باید یک شیء JSON باشد.');
        $payload = [];
        foreach (['merchant_id', 'mobile', 'expire_at', 'max_daily_count', 'max_monthly_count', 'max_amount', 'callback_url'] as $field) {
            $value = $input->$field ?? null;
            if (!is_string($value) || trim($value) === '') {
                throw new AppError(400, 'مقدار ' . $field . ' را به‌صورت رشته وارد کنید.');
            }
            $payload[$field] = trim($value);
        }
        if (strlen($payload['merchant_id']) !== 36) {
            throw new AppError(400, 'کد پذیرنده زرین‌پال باید ۳۶ کاراکتر باشد.');
        }
        if (isset($input->ssn)) {
            if (!is_string($input->ssn)) throw new AppError(400, 'کد ملی را به‌صورت رشته وارد کنید.');
            if (trim($input->ssn) !== '') $payload['ssn'] = trim($input->ssn);
        }
        return $payload;
    }

    public function prepare(string $service, array $values, object $input): array {
        $id = $input->endpoint ?? null;
        $endpoint = is_string($id) ? ($this->catalog->endpoints($service)[$id] ?? null) : null;
        if (!$endpoint) throw new AppError(404, 'مسیر تست پیدا نشد.');
        $payman = $service === 'post' && $id === 'payman_request';
        $url = preg_replace_callback('/\{\{(\w+)\}\}/', static function (array $match) use ($values): string {
            $value = $values[$match[1]] ?? '';
            if (!preg_match('/^[\w=-]+$/D', $value)) throw new AppError(400, 'مقدار ' . $match[1] . ' را بررسی کنید.');
            return $value;
        }, $endpoint['url']);
        $body = null;
        if ($endpoint['method'] === 'POST') {
            try {
                if (!is_string($input->body ?? null)) throw new JsonException();
                $parsed = json_decode($input->body, false, 512, JSON_THROW_ON_ERROR);
                $payload = $payman ? $this->paymanPayload($parsed) : $this->replaceBody($parsed, $values, $service === 'post');
                $body = json_encode($payload, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new AppError(400, 'بدنه درخواست باید JSON معتبر باشد.');
            }
        }
        return ['url' => $url, 'method' => $endpoint['method'], 'body' => $body];
    }

    public function send(array $request, ?string $auth, int $timeout): array {
        $start = hrtime(true);
        $result = $this->client->upstream($request['url'], $start + $timeout * 1_000_000_000,
            $request['method'], $auth, $request['body']);
        return $result + ['ms' => (int) round((hrtime(true) - $start) / 1e6), 'url' => $request['url']];
    }

    public function shipping(string $service, array $values, object $input, int $timeout): array {
        $id = $input->endpoint ?? null;
        $result = $this->send($this->prepare($service, $values, $input), $values['auth'] ?? null, $timeout);
        $data = $result['status'] >= 200 && $result['status'] < 300 ? json_decode($result['body'], true) : null;
        $entries = $data['entries'] ?? [];
        $first = $entries['list'][0] ?? [];
        $captured = [];
        $fill = static function (string $name, mixed $value, bool $overwrite = false) use (&$captured, $values): void {
            if (($overwrite || ($values[$name] ?? '') === '') && (is_numeric($value) || is_string($value)) && $value !== '') {
                $captured[$name] = (string) $value;
            }
        };
        if ($id === 'shop_list') $fill('shop_id', $first['id'] ?? null);
        if ($service === 'post') {
            if ($id === 'register') {
                $fill('order_id', $entries['order_id'] ?? null, true);
                $fill('order_uuid', $entries['id'] ?? null, true);
            }
            if ($id === 'order_list') {
                $fill('order_id', $first['order_id'] ?? null);
                $fill('order_uuid', $first['id'] ?? null);
            }
            if ($id === 'task_list') $fill('task_id', $first['id'] ?? $first['task_id'] ?? null);
        } else {
            if ($id === 'register') $fill('order_uuid', $entries['uuid'] ?? null, true);
            if ($id === 'full_detail') $fill('hash', ($entries['order'] ?? $data['order'] ?? [])['hash'] ?? null, true);
            if ($id === 'filter') {
                $fill('order_uuid', $first['uuid'] ?? null);
                $fill('hash', ($service === 'tipax' ? ($first['hash_raw'] ?? null) : null) ?: ($first['hash'] ?? null));
            }
        }
        return $result + ['captured' => (object) $captured];
    }
}
