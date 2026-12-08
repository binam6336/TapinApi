<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\ApiInput;
use App\Services\ShippingCatalog;
use App\Services\WalletDeduction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class WalletController
{
    public function index(ShippingCatalog $catalog): View
    {
        return view('wallet', ['endpoint' => $catalog->endpoints('post')['register']]);
    }

    public function run(Request $request, ApiInput $input, WalletDeduction $wallet): JsonResponse
    {
        $result = $wallet->run($input->read($request));
        $status = $result['httpStatus'] ?? 200;
        unset($result['httpStatus']);
        return response()->json($result, $status, [], JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
