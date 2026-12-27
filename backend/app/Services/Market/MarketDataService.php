<?php

namespace App\Services\Market;

use InvalidArgumentException;

/**
 * Convierte las respuestas de los proveedores en cifras con un formato cerrado. No se copia
 * texto libre de internet (noticias, descripciones): solo números y nombres validados.
 */
class MarketDataService
{
    public function __construct(private readonly MarketGateway $gateway) {}

    /**
     * @param  array<int, array{symbol: string, name: string, kind: string, id?: ?string}>  $assets
     * @return array<string, array<string, mixed>> cotizaciones por símbolo (faltan las no disponibles)
     */
    public function quotes(array $assets): array
    {
        $quotes = [];
        $crypto = [];
        foreach ($assets as $asset) {
            if ($asset['kind'] === 'crypto') {
                $crypto[$asset['id'] ?? strtolower($asset['symbol'])] = $asset;
            } elseif ($quote = $this->stockQuote($asset)) {
                $quotes[$asset['symbol']] = $quote;
            }
        }

        return $quotes + $this->cryptoQuotes($crypto);
    }

    public function usdMxn(): ?float
    {
        $rate = $this->tryGet('exchange-rate', 'latest/USD')['rates']['MXN'] ?? null;

        return is_numeric($rate) && $rate > 1 ? (float) $rate : null;
    }

    /**
     * @param  array<int, string>  $teams  alias normalizados; vacío = toda la liga
     * @return array<int, array<string, mixed>>
     */
    public function scores(string $league, array $teams = [], int $limit = 5): array
    {
        $events = $this->tryGet('odds', "sports/{$league}/scores", ['daysFrom' => 3]);
        $scores = [];

        foreach ($events as $event) {
            $home = $this->label($event['home_team'] ?? null);
            $away = $this->label($event['away_team'] ?? null);
            if ($home === null || $away === null || ! $this->matches([$home, $away], $teams)) {
                continue;
            }
            $points = collect($event['scores'] ?? [])->pluck('score', 'name');
            $scores[] = [
                'league' => config("market.leagues.{$league}.name"),
                'home_team' => $home,
                'away_team' => $away,
                'home_score' => $this->points($points[$event['home_team']] ?? null),
                'away_score' => $this->points($points[$event['away_team']] ?? null),
                'completed' => ($event['completed'] ?? false) === true,
                'commence_time' => $this->date($event['commence_time'] ?? null),
                'source' => 'The Odds API',
            ];
        }

        // Primero lo jugado o en juego, del más reciente al más antiguo.
        usort($scores, fn ($a, $b) => [$b['home_score'] !== null, $b['commence_time']] <=> [$a['home_score'] !== null, $a['commence_time']]);

        return array_slice($scores, 0, $limit);
    }

    /** @param array<string, mixed> $asset */
    private function stockQuote(array $asset): ?array
    {
        $data = $this->tryGet('finnhub', 'quote', ['symbol' => $asset['symbol']]);
        $price = $this->positive($data['c'] ?? null);
        if ($price === null) {
            return null; // Finnhub responde c = 0 si no conoce el símbolo
        }

        return $this->quote($asset, $price, 'Finnhub', [
            'change_pct' => is_numeric($data['dp'] ?? null) ? round((float) $data['dp'], 4) : null,
            'previous_close' => $this->positive($data['pc'] ?? null),
            'day_high' => $this->positive($data['h'] ?? null),
            'day_low' => $this->positive($data['l'] ?? null),
            'as_of' => $this->timestamp($data['t'] ?? null),
        ]);
    }

    /**
     * @param  array<string, array<string, mixed>>  $assets  por id de CoinGecko
     * @return array<string, array<string, mixed>>
     */
    private function cryptoQuotes(array $assets): array
    {
        if ($assets === []) {
            return [];
        }
        $data = $this->tryGet('coingecko', 'simple/price', [
            'ids' => implode(',', array_keys($assets)),
            'vs_currencies' => 'usd',
            'include_24hr_change' => 'true',
            'include_last_updated_at' => 'true',
        ]);

        $quotes = [];
        foreach ($assets as $id => $asset) {
            $price = $this->positive($data[$id]['usd'] ?? null);
            if ($price !== null) {
                $change = $data[$id]['usd_24h_change'] ?? null;
                $quotes[$asset['symbol']] = $this->quote($asset, $price, 'CoinGecko', [
                    'change_pct' => is_numeric($change) ? round((float) $change, 4) : null,
                    'as_of' => $this->timestamp($data[$id]['last_updated_at'] ?? null),
                ]);
            }
        }

        return $quotes;
    }

    /** @param array<string, mixed> $asset @param array<string, mixed> $extra */
    private function quote(array $asset, float $price, string $source, array $extra): array
    {
        return [
            'symbol' => $asset['symbol'],
            'name' => $asset['name'],
            'kind' => $asset['kind'],
            'currency' => 'USD',
            'price' => $price,
            'source' => $source,
        ] + $extra;
    }

    /** @param array<string, mixed> $query @return array<mixed> */
    private function tryGet(string $provider, string $path, array $query = []): array
    {
        try {
            return $this->gateway->get($provider, $path, $query);
        } catch (MarketUnavailable|InvalidArgumentException) {
            return [];
        }
    }

    /** @param array<int, string> $names @param array<int, string> $teams */
    private function matches(array $names, array $teams): bool
    {
        if ($teams === []) {
            return true;
        }
        $haystack = MarketQuestionParser::normalize(implode(' | ', $names));

        return collect($teams)->contains(fn (string $team) => str_contains($haystack, $team));
    }

    private function label(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[\p{L}\p{N} .\'&()\/\-]{1,60}$/uD', $value) ? $value : null;
    }

    private function points(mixed $value): ?int
    {
        return is_numeric($value) && $value >= 0 && $value <= 999 ? (int) $value : null;
    }

    private function positive(mixed $value): ?float
    {
        return is_numeric($value) && $value > 0 ? (float) $value : null;
    }

    private function timestamp(mixed $value): ?string
    {
        return is_numeric($value) && $value > 0 ? gmdate('Y-m-d\TH:i:s\Z', (int) $value) : null;
    }

    private function date(mixed $value): ?string
    {
        $time = is_string($value) ? strtotime($value) : false;

        return $time === false ? null : $this->timestamp($time);
    }
}
