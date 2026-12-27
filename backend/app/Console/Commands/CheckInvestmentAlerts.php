<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\InvestmentAlert;
use Illuminate\Support\Facades\Mail;
use App\Mail\InvestmentAlertMail;
use App\Services\Market\MarketGateway;
use App\Services\Market\MarketUnavailable;
use InvalidArgumentException;

class CheckInvestmentAlerts extends Command
{
    protected $signature = 'alerts:check';
    protected $description = 'Check active investment alerts against current prices (simulated logic for API)';

    public function handle(MarketGateway $market)
    {
        $alerts = InvestmentAlert::where('is_active', true)->with('user')->get();
        if ($alerts->isEmpty()) {
            return;
        }

        // Group by symbol to optimize API calls
        $symbols = $alerts->pluck('symbol')->unique()->values()->all();

        // Very basic mock API fetching to avoid hard-coding Binance/Finnhub logic in Laravel without a service wrapper
        // In a real scenario, this would use Finnhub API for stocks and Binance API for crypto
        // For the sake of this implementation, we will query Binance for crypto and Finnhub for stocks

        // We'll separate them by checking if it ends in USDT for Binance, else Finnhub
        // Note: The frontend normalizes crypto symbols to lower case 'bitcoin' etc, but let's assume 
        // the frontend sent the proper Coingecko ID or Ticker.
        
        $prices = [];

        foreach ($symbols as $symbol) {
            // Simple heuristic: if it has more than 5 chars, it's likely a crypto ID like 'bitcoin'
            // We use CoinGecko here just to get the price reliably in USD
            $isCrypto = strlen($symbol) > 5 || in_array($symbol, ['btc', 'eth', 'sol', 'ada']);
            try {
                // MarketGateway valida el símbolo: antes se concatenaba en la URL junto a la llave.
                $prices[$symbol] = $isCrypto
                    ? $market->get('coingecko', 'simple/price', ['ids' => $symbol, 'vs_currencies' => 'usd'])[$symbol]['usd'] ?? null
                    : $market->get('finnhub', 'quote', ['symbol' => $symbol])['c'] ?? null;
            } catch (MarketUnavailable|InvalidArgumentException) {
                // Sin precio no se evalúa la alerta.
            }
        }

        foreach ($alerts as $alert) {
            $currentPrice = $prices[$alert->symbol] ?? null;
            if (!$currentPrice) continue;

            $triggered = false;
            
            if ($alert->direction === 'up' && $currentPrice >= $alert->target_price) {
                $triggered = true;
            } else if ($alert->direction === 'down' && $currentPrice <= $alert->target_price) {
                $triggered = true;
            }

            if ($triggered) {
                Mail::to($alert->user->email)->send(new InvestmentAlertMail($alert, $currentPrice));
                $alert->update(['is_active' => false]);
            }
        }
    }
}
