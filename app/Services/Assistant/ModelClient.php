<?php
declare(strict_types=1);

namespace App\Services\Assistant;

use App\Services\AppError;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class ModelClient
{
    public static function decode(string $reply): array
    {
        $json = preg_replace('/^\s*```(?:json)?\s*|\s*```\s*$/i', '', $reply);
        $decoded = json_decode($json, true);
        return is_array($decoded) ? $decoded : [];
    }

    public function complete(array $messages, bool $planning = false): string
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
            ->connectTimeout(6)->timeout(max(5, min(120, (int) config('assistant.timeout'))));
        if ($key !== '') {
            $client->withToken($key);
        }
        try {
            $response = $client->post($url, [
                'model' => $model,
                'messages' => $messages,
                'temperature' => 0,
                'top_p' => 0.9,
                'stream' => false,
                'max_tokens' => $planning
                    ? max(1000, min(12000, (int) config('assistant.analysis_max_tokens')))
                    : max(256, min(4000, (int) config('assistant.max_tokens'))),
            ]);
        } catch (ConnectionException) {
            throw new AppError(504, 'ارتباط با سرویس مدل برقرار نشد یا زمان پاسخ تمام شد.');
        }

        if (!$response->successful()) {
            throw new AppError($response->status() === 429 ? 429 : 502, match ($response->status()) {
                401, 403 => 'سرویس مدل دسترسی را نپذیرفت. کلید و مدل را بررسی کنید.',
                429 => 'سرویس مدل به سقف درخواست رسیده است. کمی بعد دوباره تلاش کنید.',
                default => 'سرویس مدل پاسخ معتبر نداد. تنظیمات یا وضعیت سرویس را بررسی کنید.',
            });
        }
        $choice = $response->json('choices.0');
        $content = $choice['message']['content'] ?? null;
        if (!is_string($content) || trim($content) === '' || ($choice['finish_reason'] ?? null) === 'content_filter'
            || ($planning && ($choice['finish_reason'] ?? null) === 'length')) {
            throw new AppError(502, 'پاسخ مدل ناقص یا نامعتبر بود. دوباره تلاش کنید.');
        }
        return trim($content);
    }
}
