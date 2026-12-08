<?php
declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Cache;

final class WalletDeduction
{
    // The signed difference of two balances must also remain exact in the browser.
    private const MAX_AMOUNT = 4_503_599_627_370_495;
    public function __construct(private ConnectionStore $store, private CredentialCipher $cipher, private ShippingService $shipping)
    {
    }

    public function run(object $input): array
    {
        $id = $input->profileId ?? null;
        if (!is_int($id) || $id <= 0) throw new AppError(400, 'یک اتصال ذخیره‌شدهٔ پست انتخاب کنید.');
        $timeout = $input->timeout ?? 18;
        if (!is_int($timeout) || $timeout < 1 || $timeout > 60) {
            throw new AppError(400, 'زمان انتظار باید یک عدد صحیح بین ۱ و ۶۰ ثانیه باشد.');
        }
        $key = CredentialCipher::configuredKey();
        $profile = $this->store->profile($this->store->pdo(), 'post', $id);
        $values = $this->cipher->unseal($profile['data'], $key);
        $auth = $values['auth'] ?? '';
        if ($auth === '') throw new AppError(400, 'توکن را در اتصال ذخیره‌شدهٔ پست وارد کنید.');
        $register = $this->shipping->prepare('post', $values, (object) ['endpoint'=>'register', 'body'=>$input->body ?? null]);
        $payload = json_decode($register['body']);
        $shop = $payload->shop_id ?? null;
        if ((!is_string($shop) && !is_int($shop)) || !preg_match('/\A[a-z0-9_-]+\z/i', (string) $shop)) {
            throw new AppError(400, 'شناسهٔ فروشگاه را در اتصال یا JSON ثبت سفارش وارد کنید.');
        }
        $manualId = $payload->manual_id ?? null;
        if ($manualId !== null && (!is_string($manualId) || trim($manualId) === '')) {
            throw new AppError(400, 'مقدار manual_id در صورت وارد شدن باید رشته‌ای غیرخالی باشد.');
        }
        $credit = $this->shipping->prepare('post', [], (object) [
            'endpoint'=>'credit', 'body'=>json_encode(['shop_id'=>(string) $shop], JSON_THROW_ON_ERROR),
        ]);

        $lock = Cache::lock('tapin-wallet:'.hash('sha256', strtolower(trim((string) $shop))), $timeout * 3 + 15);
        $result = $lock->get(fn () => $this->measure($credit, $register, $auth, $timeout, $manualId));
        if ($result === false) throw new AppError(409, 'بررسی کیف پول این فروشگاه در حال انجام است. پس از پایان آن دوباره بررسی کنید.');
        return $result;
    }

    private function measure(array $credit, array $register, string $auth, int $timeout, ?string $manualId): array
    {
        $initial = $this->credit($credit, $auth, $timeout);
        if (isset($initial['error'])) {
            return [
                'httpStatus' => $initial['status'],
                'error' => 'موجودی اولیه خوانده نشد و سفارشی ارسال نشد. '.$initial['error'],
                'balanceFailure' => ['stage'=>'before', 'response'=>$initial['response']],
            ];
        }
        $before = $initial['amount'];

        $order = null;
        $orderError = null;
        $orderState = 'unknown';
        $cost = null;
        try {
            $order = $this->shipping->send($register, $auth, $timeout);
            $payload = $this->decodeResponse($order['body']);
            $providerStatus = $this->wholeNumber($payload['returns']['status'] ?? null);
            if ($this->successful($order) && $providerStatus === 200) {
                $orderState = 'accepted';
                $cost = $this->wholeNumber($payload['entries']['total_price'] ?? null);
            } elseif ($order['status'] < 500 && $providerStatus !== null && $providerStatus !== 200) {
                $orderState = 'rejected';
                $orderError = 'تاپین ثبت را نپذیرفت. جزئیات را در پاسخ ثبت سفارش ببینید.';
            } else {
                $orderError = 'نتیجهٔ ثبت قطعی نیست. پیش از ارسال مجدد، وضعیت سفارش را در پنل تاپین بررسی کنید.';
            }
        } catch (AppError $error) {
            $orderError = $error->getMessage().' نتیجهٔ ثبت قطعی نیست. وضعیت سفارش را در پنل تاپین بررسی کنید.';
        }

        $final = $this->credit($credit, $auth, $timeout);
        $after = $final['amount'] ?? null;
        $balanceError = isset($final['error']) ? 'موجودی بعد از ثبت خوانده نشد. '.$final['error'] : null;
        $balanceFailure = $balanceError === null ? null : ['stage'=>'after', 'response'=>$final['response']];
        $deducted = $after === null ? null : $before - $after;

        return compact('before', 'after', 'deducted', 'cost', 'order', 'orderState', 'orderError',
            'balanceError', 'balanceFailure', 'manualId');
    }

    private function credit(array $request, string $auth, int $timeout): array
    {
        try {
            $result = $this->shipping->send($request, $auth, $timeout);
        } catch (AppError $error) {
            return ['status'=>$error->getCode(), 'error'=>$error->getMessage(), 'response'=>null];
        }
        $payload = $this->decodeResponse($result['body']);
        $credit = $this->wholeNumber($payload['entries']['credit'] ?? null);
        if ($this->successful($result) && $this->wholeNumber($payload['returns']['status'] ?? null) === 200 && $credit !== null) {
            return ['amount'=>$credit];
        }

        // Preserve the upstream reply without exposing the saved authorization value if it was echoed.
        $token = preg_replace('/^\S+\s+/', '', $auth);
        if ($token !== '') $result['body'] = str_replace($token, '[redacted]', $result['body']);
        return ['status'=>502, 'error'=>'تاپین اعتبار معتبر فروشگاه را برنگرداند.', 'response'=>$result];
    }

    private function successful(array $response): bool
    {
        return $response['status'] >= 200 && $response['status'] < 300;
    }

    private function decodeResponse(string $body): array
    {
        if (str_starts_with($body, "\xEF\xBB\xBF")) $body = substr($body, 3);
        $payload = json_decode($body, true);
        return is_array($payload) ? $payload : [];
    }

    private function wholeNumber(mixed $value): ?int
    {
        if (is_float($value)) {
            if (!is_finite($value) || floor($value) !== $value || abs($value) > self::MAX_AMOUNT) return null;
            return (int) $value;
        }
        if (is_string($value)) {
            if (!preg_match('/\A([+-]?)([0-9]+)(?:\.0+)?\z/', trim($value), $parts)) return null;
            $value = $parts[1].(ltrim($parts[2], '0') ?: '0');
        } elseif (!is_int($value)) {
            return null;
        }
        $amount = filter_var($value, FILTER_VALIDATE_INT, ['options'=>[
            'min_range'=>-self::MAX_AMOUNT, 'max_range'=>self::MAX_AMOUNT,
        ]]);
        return $amount === false ? null : $amount;
    }
}
