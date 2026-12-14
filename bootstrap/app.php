<?php

use App\Services\AppError;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->remove([TrimStrings::class, ConvertEmptyStringsToNull::class]);
        $middleware->validateCsrfTokens(except: ['api/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (AppError $error) {
            if ($error->getCode() === 500) {
                Log::error($error->getMessage());
            }
            return false;
        });
        $exceptions->render(function (AppError $error, Request $request) {
            $body = ['error' => $error->getMessage()];
            if ($error->upstream !== null) $body['upstream'] = $error->upstream;
            return response()->json($body, $error->getCode(), [], JSON_INVALID_UTF8_SUBSTITUTE);
        });
        $exceptions->render(function (HttpExceptionInterface $error, Request $request) {
            if (!$request->is('api/*')) return null;
            return response()->json(['error' => match ($error->getStatusCode()) {
                404 => 'مسیر پیدا نشد.',
                405 => 'روش درخواست نامعتبر است.',
                413 => 'درخواست بیش از حد بزرگ است.',
                default => 'درخواست ناموفق بود.',
            }], $error->getStatusCode(), $error->getHeaders());
        });
        $exceptions->render(function (Throwable $error, Request $request) {
            if ($request->is('api/*') && !config('app.debug')) {
                return response()->json(['error' => 'خطای داخلی برنامه. گزارش خطای سرور را بررسی کنید.'], 500);
            }
            return null;
        });
    })->create();
