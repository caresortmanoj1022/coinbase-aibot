<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Coinbase\CoinbaseException;
use App\Services\Market\PerpMarket;
use Illuminate\Http\JsonResponse;

class MarketController extends Controller
{
    public function perp(PerpMarket $market): JsonResponse
    {
        try {
            return response()->json($market->snapshot());
        } catch (CoinbaseException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }
    }

    /** Results of the live BTC Perp holding-time study, when published. */
    public function perpStudy(): JsonResponse
    {
        $path = resource_path('demo/perp_study.json');
        abort_unless(is_file($path), 404, 'The BTC Perp study is still running.');

        return response()->json(json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR));
    }
}
