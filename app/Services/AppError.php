<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class AppError extends RuntimeException {
    public function __construct(int $status, string $message, public readonly ?array $upstream = null) {
        parent::__construct($message, $status);
    }
}
