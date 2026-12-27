<?php

/*
|--------------------------------------------------------------------------
| Salida a internet para datos de mercado (única lista permitida)
|--------------------------------------------------------------------------
|
| Todo lo que no esté aquí se rechaza (MarketGateway). Las llaves viven solo en el
| backend: nunca se envían al navegador ni al servicio de IA.
|
| - proxy: true  -> el frontend puede usarlo con GET /api/market/{provider}/{path}
| - paths        -> expresiones regulares de las rutas permitidas
| - params       -> parámetros permitidos y su formato (los demás se rechazan)
*/

$text = '/^[\p{L}\p{N} .\'&\-]{1,60}$/u';
$sportKey = '[a-z0-9_]{1,50}';

$apiSports = fn (string $host) => [
    'base_url' => "https://{$host}.api-sports.io",
    'key' => env('API_SPORTS_KEY'),
    'auth' => ['header', 'x-apisports-key'],
    'paths' => ['/^(teams|leagues)$/'],
    'params' => ['search' => $text],
    'ttl' => 86400,
    'proxy' => true,
];

return [
    'timeout' => 8,
    'connect_timeout' => 4,

    'providers' => [
        'finnhub' => [
            'base_url' => 'https://finnhub.io/api/v1',
            'key' => env('FINNHUB_API_KEY'),
            'auth' => ['header', 'X-Finnhub-Token'],
            'paths' => ['/^quote$/'],
            'params' => ['symbol' => '/^[A-Za-z0-9.:\-]{1,20}$/'],
            'ttl' => 60,
            'proxy' => true,
        ],
        'fmp' => [
            'base_url' => 'https://financialmodelingprep.com/stable',
            'key' => env('FMP_API_KEY'),
            'auth' => ['query', 'apikey'],
            'paths' => ['/^profile$/'],
            'params' => ['symbol' => '/^[A-Za-z0-9.\-]{1,20}$/'],
            'ttl' => 86400,
            'proxy' => true,
        ],
        'odds' => [
            'base_url' => 'https://api.the-odds-api.com/v4',
            'key' => env('ODDS_API_KEY'),
            'auth' => ['query', 'apiKey'],
            'paths' => ["/^sports\/{$sportKey}\/(odds|scores)$/"],
            'params' => [
                'regions' => '/^(us|uk|eu|au)$/',
                'markets' => '/^h2h$/',
                'oddsFormat' => '/^decimal$/',
                'daysFrom' => '/^[1-3]$/',
            ],
            'trailing_slash' => true,
            'ttl' => 300,
            'proxy' => true,
        ],
        'api-sports-football' => $apiSports('v3.football'),
        'api-sports-americanfootball' => $apiSports('v1.american-football'),
        'api-sports-basketball' => $apiSports('v1.basketball'),
        'api-sports-baseball' => $apiSports('v1.baseball'),
        'api-sports-hockey' => $apiSports('v1.hockey'),
        'sportmonks' => [
            'base_url' => 'https://api.sportmonks.com/v3/football',
            'key' => env('SPORTMONKS_API_KEY'),
            'auth' => ['query', 'api_token'],
            'paths' => ['/^(teams|leagues)\/search\/[\p{L}\p{N} .\'&\-]{1,60}$/u'],
            'params' => [],
            'ttl' => 86400,
            'proxy' => true,
        ],
        // Sin llave; solo los usa el backend (el frontend los consulta directo).
        'coingecko' => [
            'base_url' => 'https://api.coingecko.com/api/v3',
            'key' => null,
            'auth' => null,
            'paths' => ['/^simple\/price$/'],
            'params' => [
                'ids' => '/^[a-z0-9,\-]{1,300}$/',
                'vs_currencies' => '/^usd$/',
                'include_24hr_change' => '/^true$/',
                'include_last_updated_at' => '/^true$/',
            ],
            'ttl' => 60,
            'proxy' => false,
        ],
        'exchange-rate' => [
            'base_url' => 'https://open.er-api.com/v6',
            'key' => null,
            'auth' => null,
            'paths' => ['/^latest\/USD$/'],
            'params' => [],
            'ttl' => 3600,
            'proxy' => false,
        ],
    ],

    /*
    | Catálogo del chat. Los alias van en minúsculas y sin acentos.
    | brand = true: también es una marca de consumo ("pagar Netflix"), así que solo cuenta
    | como activo si el mensaje habla explícitamente de acciones o de bolsa.
    */
    'assets' => [
        ['symbol' => 'AAPL', 'name' => 'Apple', 'kind' => 'stock', 'brand' => true, 'aliases' => ['apple']],
        ['symbol' => 'MSFT', 'name' => 'Microsoft', 'kind' => 'stock', 'brand' => true, 'aliases' => ['microsoft']],
        ['symbol' => 'NVDA', 'name' => 'NVIDIA', 'kind' => 'stock', 'aliases' => ['nvidia']],
        ['symbol' => 'TSLA', 'name' => 'Tesla', 'kind' => 'stock', 'aliases' => ['tesla']],
        ['symbol' => 'AMZN', 'name' => 'Amazon', 'kind' => 'stock', 'brand' => true, 'aliases' => ['amazon']],
        ['symbol' => 'GOOGL', 'name' => 'Alphabet (Google)', 'kind' => 'stock', 'brand' => true, 'aliases' => ['google', 'alphabet']],
        ['symbol' => 'META', 'name' => 'Meta', 'kind' => 'stock', 'brand' => true, 'aliases' => ['facebook', 'meta platforms']],
        ['symbol' => 'AMD', 'name' => 'AMD', 'kind' => 'stock', 'aliases' => ['amd']],
        ['symbol' => 'INTC', 'name' => 'Intel', 'kind' => 'stock', 'aliases' => ['intel']],
        ['symbol' => 'NFLX', 'name' => 'Netflix', 'kind' => 'stock', 'brand' => true, 'aliases' => ['netflix']],
        ['symbol' => 'SPOT', 'name' => 'Spotify', 'kind' => 'stock', 'brand' => true, 'aliases' => ['spotify']],
        ['symbol' => 'DIS', 'name' => 'Disney', 'kind' => 'stock', 'brand' => true, 'aliases' => ['disney']],
        ['symbol' => 'KO', 'name' => 'Coca-Cola', 'kind' => 'stock', 'brand' => true, 'aliases' => ['coca cola', 'coca-cola']],
        ['symbol' => 'WMT', 'name' => 'Walmart', 'kind' => 'stock', 'brand' => true, 'aliases' => ['walmart']],
        ['symbol' => 'SPY', 'name' => 'SPDR S&P 500 ETF', 'kind' => 'etf', 'aliases' => ['s&p 500', 'sp500', 's&p500']],
        ['symbol' => 'VOO', 'name' => 'Vanguard S&P 500 ETF', 'kind' => 'etf', 'aliases' => ['voo']],
        ['symbol' => 'QQQ', 'name' => 'Invesco QQQ', 'kind' => 'etf', 'aliases' => ['qqq', 'nasdaq']],
        ['symbol' => 'BTC', 'name' => 'Bitcoin', 'kind' => 'crypto', 'id' => 'bitcoin', 'aliases' => ['bitcoin', 'btc']],
        ['symbol' => 'ETH', 'name' => 'Ethereum', 'kind' => 'crypto', 'id' => 'ethereum', 'aliases' => ['ethereum', 'eth']],
        ['symbol' => 'SOL', 'name' => 'Solana', 'kind' => 'crypto', 'id' => 'solana', 'aliases' => ['solana']],
        ['symbol' => 'XRP', 'name' => 'XRP', 'kind' => 'crypto', 'id' => 'ripple', 'aliases' => ['xrp', 'ripple']],
        ['symbol' => 'ADA', 'name' => 'Cardano', 'kind' => 'crypto', 'id' => 'cardano', 'aliases' => ['cardano']],
        ['symbol' => 'DOGE', 'name' => 'Dogecoin', 'kind' => 'crypto', 'id' => 'dogecoin', 'aliases' => ['dogecoin', 'doge']],
        ['symbol' => 'DOT', 'name' => 'Polkadot', 'kind' => 'crypto', 'id' => 'polkadot', 'aliases' => ['polkadot']],
    ],

    'leagues' => [
        'soccer_mexico_ligamx' => [
            'name' => 'Liga MX',
            'aliases' => ['liga mx', 'liga mexicana'],
            'teams' => ['club america', 'america', 'chivas', 'guadalajara', 'cruz azul', 'pumas', 'tigres', 'monterrey', 'rayados', 'toluca', 'pachuca', 'santos laguna', 'leon', 'atlas', 'morelia', 'necaxa', 'puebla', 'queretaro', 'tijuana', 'juarez', 'mazatlan'],
        ],
        'soccer_spain_la_liga' => [
            'name' => 'La Liga',
            'aliases' => ['la liga', 'liga espanola'],
            'teams' => ['real madrid', 'barcelona', 'atletico madrid', 'sevilla', 'real sociedad', 'villarreal', 'athletic bilbao', 'betis', 'valencia', 'girona'],
        ],
        'soccer_epl' => [
            'name' => 'Premier League',
            'aliases' => ['premier league', 'premier'],
            'teams' => ['manchester city', 'manchester united', 'liverpool', 'arsenal', 'chelsea', 'tottenham', 'newcastle', 'aston villa', 'everton', 'west ham'],
        ],
        'soccer_uefa_champs_league' => [
            'name' => 'Champions League',
            'aliases' => ['champions league', 'champions'],
            'teams' => [],
        ],
        'americanfootball_nfl' => [
            'name' => 'NFL',
            'aliases' => ['nfl'],
            'teams' => ['chiefs', 'cowboys', '49ers', 'eagles', 'packers', 'steelers', 'patriots', 'raiders', 'dolphins', 'bills', 'ravens', 'bengals', 'broncos', 'chargers', 'rams', 'seahawks', 'bears', 'lions', 'vikings', 'saints', 'buccaneers', 'texans', 'colts'],
        ],
        'basketball_nba' => [
            'name' => 'NBA',
            'aliases' => ['nba'],
            'teams' => ['lakers', 'warriors', 'celtics', 'bulls', 'heat', 'knicks', 'nets', 'mavericks', 'spurs', 'nuggets', 'bucks', 'suns', 'clippers', '76ers', 'raptors', 'thunder', 'timberwolves'],
        ],
        'baseball_mlb' => [
            'name' => 'MLB',
            'aliases' => ['mlb'],
            'teams' => ['yankees', 'dodgers', 'red sox', 'mets', 'astros', 'braves', 'cubs', 'padres', 'phillies', 'blue jays'],
        ],
        'icehockey_nhl' => [
            'name' => 'NHL',
            'aliases' => ['nhl'],
            'teams' => ['maple leafs', 'bruins', 'oilers', 'canadiens', 'golden knights', 'penguins'],
        ],
    ],
];
