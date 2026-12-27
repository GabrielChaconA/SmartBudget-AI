<?php

namespace App\Http\Controllers;

use App\Services\Market\MarketGateway;
use App\Services\Market\MarketNotConfigured;
use App\Services\Market\MarketUnavailable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * SEC-01 / V-04: el navegador pide los datos de mercado aquí y las llaves se quedan en el
 * servidor. MarketGateway rechaza todo lo que no esté en config/market.php.
 */
class MarketProxyController extends Controller
{
    public function __invoke(Request $request, MarketGateway $gateway, string $provider, string $path): JsonResponse
    {
        abort_unless($gateway->isProxied($provider), 404);

        try {
            return response()->json($gateway->get($provider, $path, $request->query()));
        } catch (InvalidArgumentException) {
            abort(404);
        } catch (MarketNotConfigured) {
            return response()->json(['message' => 'Market provider not configured'], 503);
        } catch (MarketUnavailable) {
            return response()->json(['message' => 'Market data unavailable'], 502);
        }
    }
}
