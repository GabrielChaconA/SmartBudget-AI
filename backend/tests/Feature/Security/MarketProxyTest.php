<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Services\Market\MarketQuestionParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** SEC-01 / V-04: llaves solo en el backend y salida a internet con lista permitida. */
class MarketProxyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['finnhub', 'fmp', 'odds', 'sportmonks', 'api-sports-football'] as $provider) {
            config(["market.providers.{$provider}.key" => "secret-{$provider}"]);
        }
        Http::preventStrayRequests();
        Sanctum::actingAs(User::factory()->create());
    }

    public function test_forwards_allowed_request_with_server_side_key_and_caches_it(): void
    {
        Http::fake(['api.the-odds-api.com/*' => Http::response([['id' => 'x']])]);
        $url = '/api/market/odds/sports/soccer_epl/odds?regions=us&markets=h2h&oddsFormat=decimal';

        $this->getJson($url)->assertOk()->assertJsonPath('0.id', 'x');
        $this->getJson($url)->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://api.the-odds-api.com/v4/sports/soccer_epl/odds/?')
            && $r['apiKey'] === 'secret-odds');
    }

    public function test_path_segments_with_spaces_are_encoded(): void
    {
        Http::fake(['api.sportmonks.com/*' => Http::response(['data' => []])]);

        $this->getJson('/api/market/sportmonks/teams/search/Real%20Madrid')->assertOk();

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/teams/search/Real%20Madrid?api_token=secret-sportmonks'));
    }

    /** @return array<string, array{string}> */
    public static function forbidden(): array
    {
        return [
            'unknown provider' => ['evil/quote'],
            'internal-only provider' => ['coingecko/simple/price?ids=bitcoin&vs_currencies=usd'],
            'unlisted path' => ['finnhub/stock/profile2?symbol=AAPL'],
            'traversal' => ['fmp/profile/..%2F..%2Fadmin'],
            'unlisted parameter' => ['finnhub/quote?symbol=AAPL&token=x'],
            'parameter injection' => ['finnhub/quote?symbol=AAPL%26token%3Dx'],
            'array parameter' => ['finnhub/quote?symbol[]=AAPL'],
            'trailing newline' => ['finnhub/quote?symbol=AAPL%0A.'],
        ];
    }

    #[DataProvider('forbidden')]
    public function test_rejects_everything_outside_the_allowlist(string $path): void
    {
        Http::fake();
        $this->getJson("/api/market/{$path}")->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_provider_errors_do_not_leak_key_or_body(): void
    {
        Log::spy();
        Http::fake(['financialmodelingprep.com/*' => Http::response(['error' => 'bad key secret-fmp'], 403)]);
        $response = $this->getJson('/api/market/fmp/profile?symbol=AAPL')->assertStatus(502);
        $this->assertStringNotContainsString('secret', $response->getContent());

        Http::fake(['api.sportmonks.com/*' => fn () => throw new ConnectionException('failed for https://x?api_token=secret-sportmonks')]);
        $response = $this->getJson('/api/market/sportmonks/teams/search/Ajax')->assertStatus(502);
        $this->assertStringNotContainsString('secret', $response->getContent());

        Log::shouldHaveReceived('warning')->twice()->withArgs(
            fn (string $message, array $context) => ! str_contains(json_encode([$message, $context]), 'secret')
        );
    }

    public function test_missing_key_does_not_call_provider(): void
    {
        config(['market.providers.finnhub.key' => null]);
        Log::spy();
        Http::fake();
        $this->getJson('/api/market/finnhub/quote?symbol=AAPL')->assertStatus(503);
        Http::assertNothingSent();
        Log::shouldHaveReceived('warning')->once()->with('market.missing_key', ['provider' => 'finnhub']);
    }

    public function test_fmp_uses_the_stable_api(): void
    {
        Http::fake(['financialmodelingprep.com/*' => Http::response([['symbol' => 'AAPL']])]);

        $this->getJson('/api/market/fmp/profile?symbol=AAPL')->assertOk()->assertJsonPath('0.symbol', 'AAPL');

        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://financialmodelingprep.com/stable/profile?')
            && $r['symbol'] === 'AAPL');
    }

    /** @return array<string, array{string, array<int, string>, array<int, string>, bool}> */
    public static function questions(): array
    {
        return [
            'price' => ['¿A cuánto está Bitcoin?', ['BTC'], [], false],
            'brand as subscription' => ['¿Puedo pagar Netflix este mes?', [], [], true],
            'brand price is not a stock' => ['¿Qué precio tiene Spotify?', [], [], false],
            'brand as stock' => ['¿Cuánto bajaron las acciones de Netflix?', ['NFLX'], [], false],
            'ticker' => ['precio de la acción AMC', ['AMC'], [], false],
            'acronym is not a ticker' => ['¿Conviene invertir en USD o en CETES?', [], [], false],
            'shouting' => ['QUIERO INVERTIR MI DINERO', [], [], true],
            'personal' => ['¿Debería invertir en Tesla si tengo deudas?', ['TSLA'], [], true],
            'score' => ['¿Cómo quedó el Real Madrid?', [], ['soccer_spain_la_liga'], false],
            'league' => ['resultados de la NBA', [], ['basketball_nba'], false],
            'city without sports' => ['Mi viaje a Barcelona me costó mucho', [], [], true],
            'own finances' => ['¿En qué gasté más?', [], [], false],
        ];
    }

    #[DataProvider('questions')]
    public function test_question_parser(string $message, array $symbols, array $leagues, bool $personal): void
    {
        $question = app(MarketQuestionParser::class)->parse($message);

        $this->assertSame($symbols, array_column($question['assets'], 'symbol'));
        $this->assertSame($leagues, array_keys($question['leagues']));
        $this->assertSame($personal, $question['personal']);
    }
}
