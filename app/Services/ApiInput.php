<?php
declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Request;

final class ApiInput
{
    public function read(Request $request): object
    {
        if (explode(';', $request->header('Content-Type', ''), 2)[0] !== 'application/json' ||
            $request->header('Sec-Fetch-Site') === 'cross-site') {
            throw new AppError(415, 'درخواست JSON معتبر لازم است.');
        }
        $raw = $request->getContent();
        if (strlen($raw) > 262144) throw new AppError(413, 'درخواست بیش از حد بزرگ است.');
        $input = json_decode($raw);
        if (!is_object($input)) throw new AppError(400, 'درخواست JSON نامعتبر است.');
        return $input;
    }
}
