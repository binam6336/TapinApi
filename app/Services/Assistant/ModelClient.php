<?php
declare(strict_types=1);

namespace App\Services\Assistant;

use App\Services\AppError;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

final class ModelClient
{
    private const RETRY_DELAYS_MS = [350, 700, 1400];

    public static function browserTimeoutSeconds(): int
    {
        $retries = count(self::RETRY_DELAYS_MS);
        return ($retries + 1) * self::attemptTimeout() + (int) ceil(array_sum(self::RETRY_DELAYS_MS) / 1000) + 10;
    }

    private static function attemptTimeout(): int
    {
        return max(5, min(120, (int) config('assistant.timeout')));
    }

    private static function decode(string $reply): array
    {
        $json = preg_replace('/^\s*```(?:json)?\s*|\s*```\s*$/i', '', $reply);
        $decoded = json_decode($json, true);
        return is_array($decoded) ? $decoded : [];
    }

    /** The parser returns null when the response cannot be used. */
    public function complete(array $messages, Closure $parse, bool $planning = false): array
    {
        $url = trim((string) config('assistant.url'));
        $model = trim((string) config('assistant.model'));
        $key = trim((string) config('assistant.key'));
        $scheme = parse_url($url, PHP_URL_SCHEME);
        if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array($scheme, ['https', 'http'], true)
            || $model === '' || ($key === '' && config('assistant.require_key'))) {
            throw new AppError(503, 'تنظیمات AI_URL، AI_MODEL و AI_API_KEY را در .env بررسی کنید.');
        }
        if ($key !== '' && $scheme !== 'https') {
            throw new AppError(503, 'برای ارسال کلید مدل، AI_URL باید HTTPS باشد.');
        }

        $client = Http::asJson()->acceptJson()->withoutRedirecting()
            ->connectTimeout(6)->timeout(self::attemptTimeout());
        if ($key !== '') {
            $client->withToken($key);
        }
        $payload = [
            'model' => $model,
            'messages' => $messages,
            'temperature' => 0,
            'top_p' => 0.9,
            'stream' => false,
            'max_tokens' => $planning
                ? max(1000, min(12000, (int) config('assistant.analysis_max_tokens')))
                : max(256, min(4000, (int) config('assistant.max_tokens'))),
        ];

        for ($attempt = 0; ; $attempt++) {
            try {
                $response = $client->post($url, $payload);
                $status = $response->status();
                if ($response->successful()) {
                    $choice = $response->json('choices.0');
                    $content = $choice['message']['content'] ?? null;
                    $finish = $choice['finish_reason'] ?? null;
                    if ($finish === 'content_filter') {
                        throw new AppError(502, 'سرویس مدل پاسخ را فیلتر کرد.');
                    }
                    $result = is_string($content) && !($planning && $finish === 'length')
                        ? $parse(self::decode($content)) : null;
                    if ($result !== null) return $result;

                    $error = new AppError(502, $planning
                        ? 'مدل پاسخ کامل و معتبر نداد. دوباره تلاش کنید.'
                        : 'مدل پاسخ را در قالب مورد انتظار برنگرداند. دوباره تلاش کنید.');
                } else {
                    $error = new AppError($status === 429 ? 429 : 502, match ($status) {
                        401, 403 => 'سرویس مدل دسترسی را نپذیرفت. کلید و مدل را بررسی کنید.',
                        429 => 'سرویس مدل به سقف درخواست رسیده است. کمی بعد دوباره تلاش کنید.',
                        default => 'سرویس مدل پاسخ معتبر نداد. تنظیمات یا وضعیت سرویس را بررسی کنید.',
                    });
                    if (!in_array($status, [408, 429, 500, 502, 503, 504], true)) throw $error;
                }
            } catch (ConnectionException) {
                $error = new AppError(504, 'ارتباط با سرویس مدل برقرار نشد یا زمان پاسخ تمام شد.');
            }

            $delay = self::RETRY_DELAYS_MS[$attempt] ?? null;
            if ($delay === null) throw $error;
            Sleep::usleep($delay * 1000);
        }
    }
}
