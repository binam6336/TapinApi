<?php
declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Cache;

final class WalletDeduction
{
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
        if (!is_string($manualId) || trim($manualId) === '') {
            throw new AppError(400, 'شناسهٔ دستی یکتای سفارش (manual_id) را در JSON وارد کنید.');
        }
        $credit = $this->shipping->prepare('post', [], (object) [
            'endpoint'=>'credit', 'body'=>json_encode(['shop_id'=>(string) $shop], JSON_THROW_ON_ERROR),
        ]);

        $lock = Cache::lock('tapin-wallet:'.hash('sha256', strtolower(trim((string) $shop))), $timeout * 3 + 15);
        $result = $lock->get(fn () => $this->measure($credit, $register, $auth, $timeout, $manualId));
        if ($result === false) throw new AppError(409, 'بررسی کیف پول این فروشگاه در حال انجام است. پس از پایان آن دوباره بررسی کنید.');
        return $result;
    }

    private function measure(array $credit, array $register, string $auth, int $timeout, string $manualId): array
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
            $payload = json_decode($order['body'], true);
            $providerStatus = $payload['returns']['status'] ?? null;
            if ($this->successful($order) && in_array($providerStatus, [200, '200'], true)) {
                $orderState = 'accepted';
                $cost = $this->money($payload['entries']['total_price'] ?? null);
            } elseif ($order['status'] < 500 && is_numeric($providerStatus) && (int) $providerStatus !== 200) {
                $orderState = 'rejected';
                $orderError = 'تاپین ثبت را نپذیرفت. جزئیات را در پاسخ ثبت سفارش ببینید.';
            } else {
                $orderError = 'نتیجهٔ ثبت قطعی نیست. پیش از ارسال مجدد، سفارش را با همین شناسه در تاپین بررسی کنید.';
            }
        } catch (AppError $error) {
            $orderError = $error->getMessage().' نتیجهٔ ثبت قطعی نیست. سفارش را با همین شناسه در تاپین بررسی کنید.';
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
        $payload = json_decode($result['body'], true);
        $credit = $this->money($payload['entries']['credit'] ?? null);
        if ($this->successful($result) && in_array($payload['returns']['status'] ?? null, [200, '200'], true) && $credit !== null) {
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

    private function money(mixed $value): ?int
    {
        if (!is_int($value) && !is_string($value)) return null;
        // The signed difference of two balances must also remain exact in the browser.
        $amount = filter_var($value, FILTER_VALIDATE_INT, ['options'=>[
            'min_range'=>-4_503_599_627_370_495, 'max_range'=>4_503_599_627_370_495,
        ]]);
        return $amount === false ? null : $amount;
    }
}
