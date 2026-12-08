<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class CredentialCipher
{
    public static function configuredKey(): string
    {
        $key = config('tapin.database_key');
        if (!preg_match('/^[0-9a-f]{64}$/iD', $key)) {
            throw new AppError(500, 'کلید ۶۴ کاراکتری DATABASE_KEY را در .env تنظیم کنید.');
        }
        return hex2bin($key);
    }

    public function seal(array $values, string $key): string {
        $nonce = random_bytes(12);
        $ciphertext = openssl_encrypt(json_encode((object) $values, JSON_THROW_ON_ERROR),
            'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
        if ($ciphertext === false) throw new RuntimeException('Encryption failed.');
        return base64_encode($nonce . $tag . $ciphertext);
    }

    public function unseal(string $data, string $key): array {
        $bytes = base64_decode($data, true);
        if ($bytes === false || strlen($bytes) < 29) throw new RuntimeException('Invalid encrypted data.');
        $plaintext = openssl_decrypt(substr($bytes, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA,
            substr($bytes, 0, 12), substr($bytes, 12, 16));
        if ($plaintext === false) throw new AppError(500, 'کلید DATABASE_KEY با کلید اتصال ذخیره‌شده مطابقت ندارد.');
        return json_decode($plaintext, true, 512, JSON_THROW_ON_ERROR);
    }
}
