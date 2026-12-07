<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\TapinApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TapinController
{
    public function __invoke(Request $request, TapinApi $api, string $service, string $action): JsonResponse
    {
        $result = $api->api($request, $request->method(), $service, $action);
        return response()->json($result, 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
