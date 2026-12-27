<?php

namespace App\Services\Market;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Única salida a internet para datos de mercado. Solo hace GET a los proveedores, rutas y
 * parámetros de config/market.php; no sigue redirecciones y nunca registra ni devuelve
 * URLs, llaves o el cuerpo de un error.
 */
class MarketGateway
{
    /**
     * @param  array<string, mixed>  $query
     * @return array<mixed>
     *
     * @throws InvalidArgumentException petición fuera de la lista permitida
     * @throws MarketUnavailable
     */
    public function get(string $provider, string $path, array $query = []): array
    {
        $config = $this->provider($provider);
        $path = trim($path, '/');
        $this->assertAllowed($config, $path, $query);

        if ($config['auth'] !== null && blank($config['key'])) {
            Log::warning('market.missing_key', ['provider' => $provider]);
            throw new MarketNotConfigured("{$provider}: missing key");
        }

        ksort($query);
        $cacheKey = 'market:'.hash('sha256', json_encode([$provider, $path, $query]));
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $data = $this->fetch($provider, $config, $path, $query);
        Cache::put($cacheKey, $data, $config['ttl']);

        return $data;
    }

    public function isProxied(string $provider): bool
    {
        return (bool) config("market.providers.{$provider}.proxy", false);
    }

    /** @return array<string, mixed> */
    private function provider(string $provider): array
    {
        $providers = config('market.providers');
        if (! array_key_exists($provider, $providers)) {
            throw new InvalidArgumentException('Provider not allowed');
        }

        return $providers[$provider];
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $query
     */
    private function assertAllowed(array $config, string $path, array $query): void
    {
        $allowed = ! str_contains($path, '..')
            && collect($config['paths'])->contains(fn (string $regex) => preg_match($regex.'D', $path) === 1);
        if (! $allowed) {
            throw new InvalidArgumentException('Path not allowed');
        }

        foreach ($query as $name => $value) {
            $regex = $config['params'][$name] ?? null;
            if ($regex === null || ! is_scalar($value) || preg_match($regex.'D', (string) $value) !== 1) {
                throw new InvalidArgumentException('Parameter not allowed');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $query
     * @return array<mixed>
     */
    private function fetch(string $provider, array $config, string $path, array $query): array
    {
        $request = Http::acceptJson()
            ->withoutRedirecting()
            ->timeout(config('market.timeout'))
            ->connectTimeout(config('market.connect_timeout'));

        [$in, $name] = $config['auth'] ?? [null, null];
        if ($in === 'header') {
            $request = $request->withHeaders([$name => $config['key']]);
        } elseif ($in === 'query') {
            $query[$name] = $config['key'];
        }

        $encodedPath = implode('/', array_map('rawurlencode', explode('/', $path)));
        $url = $config['base_url'].'/'.$encodedPath.(($config['trailing_slash'] ?? false) ? '/' : '');

        try {
            $response = $request->get($url, $query);
            $status = $response->status();
            $data = $response->successful() ? $response->json() : null;
        } catch (Throwable $e) {
            // Sin mensaje: puede incluir la URL con la llave.
            Log::warning('market.request_failed', ['provider' => $provider, 'error' => $e::class]);
            throw new MarketUnavailable("{$provider}: connection");
        }

        if (! is_array($data)) {
            Log::warning('market.request_failed', ['provider' => $provider, 'status' => $status]);
            throw new MarketUnavailable("{$provider}: status {$status}");
        }

        return $data;
    }
}
