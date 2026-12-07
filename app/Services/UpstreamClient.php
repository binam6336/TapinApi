<?php
declare(strict_types=1);

namespace App\Services;


class UpstreamClient
{
    public function upstream(string $url, int $deadline, string $method = 'GET', ?string $auth = null, ?string $body = null): array {
        if (hrtime(true) >= $deadline) throw new AppError(504, 'زمان پاسخ سرویس تمام شد.');
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');
        $isIp = filter_var($host, FILTER_VALIDATE_IP) !== false;
        $records = $isIp ? [] : dns_get_record($host, DNS_A | DNS_AAAA);
        $addresses = $isIp ? [$host] : array_values(array_filter(array_map(
            static fn(array $record) => $record['ip'] ?? $record['ipv6'] ?? null, $records ?: []
        )));
        if (!$addresses) throw new AppError(502, 'آدرس سرویس پیدا نشد.');
        foreach ($addresses as $address) {
            $packed = inet_pton($address);
            if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) ||
                (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff"))) {
                throw new AppError(400, 'آدرس سرویس باید به یک مقصد عمومی اشاره کند.');
            }
        }
        $remaining = (int) ceil(($deadline - hrtime(true)) / 1e6);
        if ($remaining <= 0) throw new AppError(504, 'زمان پاسخ سرویس تمام شد.');
        $address = $addresses[0];
        $headers = ['Accept: application/json, text/html', 'Accept-Encoding: identity'];
        if ($auth !== null && $auth !== '') $headers[] = 'Authorization: ' . $auth;
        if ($body !== null) $headers[] = 'Content-Type: application/json';
        $output = '';
        $oversize = false;
        $curl = curl_init($url);
        $options = [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROXY => '',
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT_MS => $remaining, CURLOPT_TIMEOUT_MS => $remaining,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$output, &$oversize): int {
                if (strlen($output) + strlen($chunk) > 8 * 1024 * 1024) {
                    $oversize = true;
                    return 0;
                }
                $output .= $chunk;
                return strlen($chunk);
            },
        ];
        if (!$isIp) $options[CURLOPT_RESOLVE] = [$host . ':443:' . (str_contains($address, ':') ? "[$address]" : $address)];
        if ($body !== null) $options[CURLOPT_POSTFIELDS] = $body;
        curl_setopt_array($curl, $options);
        $ok = curl_exec($curl);
        $error = curl_errno($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        if ($oversize) throw new AppError(502, 'پاسخ سرویس بیش از حد بزرگ است.');
        if ($error === CURLE_OPERATION_TIMEDOUT) throw new AppError(504, 'زمان پاسخ سرویس تمام شد.');
        if ($ok === false) throw new AppError(502, 'ارتباط HTTPS با سرویس برقرار نشد.');
        return ['status' => $status, 'body' => $output];
    }
}
