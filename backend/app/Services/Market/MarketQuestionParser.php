<?php

namespace App\Services\Market;

use Illuminate\Support\Str;

/**
 * Decide con reglas fijas (sin LLM) si un mensaje pide datos de mercado o marcadores y de
 * qué activos o equipos. Solo estos símbolos salen a internet: nunca el mensaje ni los
 * datos del usuario.
 */
class MarketQuestionParser
{
    private const MAX_ASSETS = 5;

    private const MAX_LEAGUES = 2;

    /** Habla claramente de bolsa: también valen las marcas de consumo y los tickers sueltos. */
    private const STOCK_TERMS = '/\b(accion|acciones|bolsa|cotiza\w*|ticker|invert\w*|inviert\w*|inversion\w*|stocks?|shares?|invest\w*|etfs?|cripto\w*|crypto\w*)\b/';

    private const PRICE_TERMS = '/\b(precio|vale|valor|cuesta|cuanto esta|como (?:va|esta|le va)|a cuanto|a como|subi\w*|sube|baj[ao]\w*|cay\w*|caida|perdid\w*|perdi\w*|gan\w*|rendimiento|opin\w*|recom\w*|conviene|compr\w*|vend\w*|price|worth|how is|trading|drop\w*|fell|rose|loss\w*|gain\w*|buy|sell|think)\b/';

    private const SPORT_TERMS = '/\b(marcador\w*|resultado\w*|quedo|quedaron|gano|ganaron|ganar\w*|gana|perdio|perdieron|empat\w*|partidos?|juegos?|jugo|jugaron|juega|goles|apost\w*|apuest\w*|scores?|won|win|lost|lose|match|games?|played|bet)\b/';

    /** El activo se relaciona con el dinero del usuario: se responde con su contexto. */
    private const PERSONAL_TERMS = '/\b(mis?|tengo|tenemos|llevo|he|puedo|podria|deberia|deudas?|ahorros?|ingresos?|gastos?|my|mine|i have|i\'ve|can i|should i|afford)\b/';

    private const PORTFOLIO_TERMS = '/\b(inversion\w*|invert\w*|inviert\w*|portafolio|accion|acciones|activos|rentab\w*|cripto\w*|etfs?|perdid\w*|perdido|ganad\w*|ganancia\w*|rendimiento\w*|invest\w*|portfolio|stocks?|shares?|loss\w*|gains?)\b/';

    private const NOT_TICKERS = ['MXN', 'USD', 'EUR', 'IA', 'AI', 'TV', 'ETF', 'ETFS', 'SAT', 'ISR', 'IVA', 'NFL', 'NBA', 'MLB', 'NHL', 'OK', 'PC', 'MSI', 'CAT', 'CETES', 'AFORE', 'UDIS', 'SPEI', 'CDMX', 'IMSS', 'BBVA', 'GBM', 'NU', 'EUA', 'USA'];

    /**
     * @return array{personal: bool, assets: array<int, array<string, mixed>>, leagues: array<string, array<int, string>>}
     */
    public function parse(string $message): array
    {
        $text = self::normalize($message);

        return [
            'personal' => (bool) preg_match(self::PERSONAL_TERMS, $text),
            'assets' => $this->assets($message, $text),
            'leagues' => $this->leagues($text),
        ];
    }

    public function isAboutPortfolio(string $message): bool
    {
        $text = self::normalize($message);

        return preg_match(self::PORTFOLIO_TERMS, $text) === 1 || $this->hasPortfolioTypo($text);
    }

    /** "insvesriones", "inverciones": palabras largas a pocas letras de un término de inversión. */
    private function hasPortfolioTypo(string $text): bool
    {
        preg_match_all('/[a-z]{8,20}/', $text, $words);
        foreach ($words[0] as $word) {
            foreach (['inversion', 'inversiones', 'portafolio', 'criptomonedas', 'investments'] as $term) {
                if ($word[0] === $term[0] && levenshtein($word, $term) <= 3) {
                    return true;
                }
            }
        }

        return false;
    }

    /** "sí", "muéstramelos": continúa la pregunta anterior en lugar de empezar otra. */
    public function isFollowUp(string $message): bool
    {
        return preg_match('/^\W*(si|claro|ok|dale|va|por favor|muestra\w*|yes|sure|please|show)\b/', self::normalize($message)) === 1
            && str_word_count(self::normalize($message)) <= 5;
    }

    /**
     * Datos de catálogo de una inversión registrada; null si no tiene precio de mercado (apuestas).
     *
     * @return array{symbol: string, name: string, kind: string, id: ?string}|null
     */
    public function assetFor(string $symbol, string $type): ?array
    {
        $kind = match (strtolower($type)) {
            'stock', 'stocks' => 'stock',
            'etf', 'etfs' => 'etf',
            'crypto' => 'crypto',
            default => null,
        };
        if ($kind === null || preg_match('/^[A-Za-z0-9.:\-]{1,20}$/D', $symbol) !== 1) {
            return null;
        }
        $known = collect(config('market.assets'))->first(
            fn (array $a) => $a['symbol'] === strtoupper($symbol) && ($a['kind'] === 'crypto') === ($kind === 'crypto')
        );

        return [
            'symbol' => strtoupper($symbol),
            'name' => $known['name'] ?? strtoupper($symbol),
            'kind' => $kind,
            'id' => $kind === 'crypto' ? ($known['id'] ?? strtolower($symbol)) : null,
        ];
    }

    public static function normalize(string $text): string
    {
        return Str::squish(Str::lower(Str::ascii($text)));
    }

    /** @return array<int, array<string, mixed>> */
    private function assets(string $message, string $text): array
    {
        $aboutStocks = (bool) preg_match(self::STOCK_TERMS, $text);
        if (! $aboutStocks && ! preg_match(self::PRICE_TERMS, $text)) {
            return [];
        }

        $found = [];
        foreach (config('market.assets') as $asset) {
            if (($asset['brand'] ?? false) && ! $aboutStocks) {
                continue;
            }
            if ($this->mentions($text, $asset['aliases'])) {
                $found[$asset['symbol']] = $asset;
            }
        }

        // Tickers escritos en mayúsculas: "$F", "acciones de AMC".
        $pattern = $aboutStocks ? '/\$([A-Z]{1,5})\b|\b([A-Z]{2,5})\b/' : '/\$([A-Z]{1,5})\b/';
        preg_match_all($pattern, $message, $matches, PREG_SET_ORDER);
        // Un mensaje todo en mayúsculas no contiene tickers reconocibles.
        $shouting = $message === mb_strtoupper($message);
        foreach ($shouting ? [] : $matches as $match) {
            $symbol = end($match);
            if (! in_array($symbol, self::NOT_TICKERS, true) && ! isset($found[$symbol])) {
                $known = collect(config('market.assets'))->firstWhere('symbol', $symbol);
                $found[$symbol] = $known ?? ['symbol' => $symbol, 'name' => $symbol, 'kind' => 'stock'];
            }
        }

        return array_values(array_slice($found, 0, self::MAX_ASSETS));
    }

    /** @return array<string, array<int, string>> equipos mencionados por liga */
    private function leagues(string $text): array
    {
        if (! preg_match(self::SPORT_TERMS, $text)) {
            return [];
        }

        $found = [];
        foreach (config('market.leagues') as $key => $league) {
            $teams = array_values(array_filter($league['teams'], fn (string $team) => $this->mentions($text, [$team])));
            if ($teams !== [] || $this->mentions($text, $league['aliases'])) {
                $found[$key] = $teams;
            }
        }

        return array_slice($found, 0, self::MAX_LEAGUES, true);
    }

    /** @param array<int, string> $aliases */
    private function mentions(string $text, array $aliases): bool
    {
        $alternatives = implode('|', array_map(fn (string $a) => preg_quote($a, '/'), $aliases));

        return $alternatives !== '' && preg_match("/(?<![a-z0-9])(?:{$alternatives})(?![a-z0-9])/", $text) === 1;
    }
}
