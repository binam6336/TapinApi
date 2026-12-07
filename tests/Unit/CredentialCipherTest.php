<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\AppError;
use App\Services\CredentialCipher;
use PHPUnit\Framework\TestCase;

final class CredentialCipherTest extends TestCase
{
    public function test_it_reads_existing_aes_gcm_data(): void
    {
        $key = str_repeat('Q', 32);
        $nonce = str_repeat('D', 12);
        $expected = ['auth' => 'fixture-only', 'shop_id' => '123'];
        $ciphertext = openssl_encrypt(json_encode($expected), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
        $legacy = base64_encode($nonce . $tag . $ciphertext);
        $cipher = new CredentialCipher();

        self::assertSame($expected, $cipher->unseal($legacy, $key));
        self::assertSame($expected, $cipher->unseal($cipher->seal($expected, $key), $key));
        $this->expectException(AppError::class);
        $cipher->unseal($legacy, str_repeat('X', 32));
    }
}
