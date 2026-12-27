<?php

namespace App\Services\Ai;

use App\Models\Conversation;
use App\Models\User;
use App\Services\Finance\FinancialContextBuilder;
use App\Services\Market\MarketDataService;
use App\Services\Market\MarketQuestionParser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Un turno del chat: arma el contexto, consulta los datos de mercado permitidos, llama al
 * servicio de IA y guarda el par de mensajes solo si hubo respuesta.
 */
class ChatService
{
    public function __construct(
        private readonly AiServiceClient $ai,
        private readonly AiSettingsRepository $settings,
        private readonly FinancialContextBuilder $contextBuilder,
        private readonly MarketQuestionParser $parser,
        private readonly MarketDataService $market,
    ) {}

    /**
     * @return array{conversation: Conversation, reply: \App\Models\Message}
     */
    public function send(User $user, ?Conversation $conversation, string $message, string $language): array
    {
        // Antes de leer datos o salir a internet: el usuario pudo desactivar la IA.
        if (! $this->settings->aiEnabled((int) $user->id)) {
            throw new AiDisabledForUser;
        }

        $context = $this->contextBuilder->build($user);
        $question = $this->parser->parse($message);
        $marketData = $this->marketData($question);
        if ($this->parser->isAboutPortfolio($message) || $this->continuesPortfolio($conversation, $message) || ($question['personal'] && $question['assets'] !== [])) {
            $context['investments'] = $this->withCurrentPrices($context['investments']);
        }

        $response = $this->ai->chat($user, $context, $this->history($conversation), $message, $language, $marketData);
        $reply = trim((string) ($response['reply'] ?? ''));
        if ($reply === '') {
            throw new AiServiceUnavailable('empty_reply');
        }

        return DB::transaction(function () use ($user, $conversation, $message, $reply, $response) {
            $conversation ??= Conversation::create([
                'user_id' => $user->id,
                'title' => Str::limit(Str::squish($message), 60),
            ]);
            $conversation->messages()->create(['sender' => 'user', 'content' => $message]);
            $saved = $conversation->messages()->create([
                'sender' => 'assistant',
                'content' => $reply,
                'intent' => $response['intent'] ?? null,
                'prompt_version' => $response['prompt_version'] ?? null,
            ]);
            $conversation->touch();

            return ['conversation' => $conversation, 'reply' => $saved];
        });
    }

    private function continuesPortfolio(?Conversation $conversation, string $message): bool
    {
        return $conversation !== null && $this->parser->isFollowUp($message)
            && $conversation->messages()->reorder('id', 'desc')->value('intent') === 'investments';
    }

    /** @return array<int, array{role: string, content: string}> */
    private function history(?Conversation $conversation): array
    {
        if ($conversation === null) {
            return [];
        }

        return $conversation->messages()->reorder('id', 'desc')
            ->limit(config('ai.history_messages'))->get()->reverse()
            ->map(fn ($m) => [
                'role' => $m->sender === 'user' ? 'user' : 'assistant',
                'content' => Str::limit($m->content, 3900),
            ])->values()->all();
    }

    /**
     * @param  array{personal: bool, assets: array<int, array<string, mixed>>, leagues: array<string, array<int, string>>}  $question
     * @return array<string, mixed>|null
     */
    private function marketData(array $question): ?array
    {
        if ($question['assets'] === [] && $question['leagues'] === []) {
            return null;
        }

        $quotes = $this->market->quotes($question['assets']);
        $unavailable = [];
        foreach ($question['assets'] as $asset) {
            if (! isset($quotes[$asset['symbol']])) {
                $unavailable[] = $asset['name'];
            }
        }

        $scores = [];
        foreach ($question['leagues'] as $league => $teams) {
            $found = $this->market->scores($league, $teams);
            if ($found === []) {
                $unavailable[] = $teams !== [] ? Str::title($teams[0]) : config("market.leagues.{$league}.name");
            }
            $scores = [...$scores, ...$found];
        }

        return [
            'personal' => $question['personal'],
            'quotes' => array_values($quotes),
            'scores' => array_slice($scores, 0, 10),
            'unavailable' => array_values(array_unique($unavailable)),
        ];
    }

    /**
     * Precio actual en la moneda en que se registró cada inversión. Solo sale el símbolo.
     *
     * @param  array<int, array<string, mixed>>  $investments
     * @return array<int, array<string, mixed>>
     */
    private function withCurrentPrices(array $investments): array
    {
        $assets = [];
        foreach (array_slice($investments, 0, config('ai.context.max_priced_investments')) as $i => $investment) {
            if ($asset = $this->parser->assetFor($investment['symbol'], (string) $investment['type'])) {
                $assets[$i] = $asset;
            }
        }
        if ($assets === []) {
            return $investments;
        }

        $quotes = $this->market->quotes(array_values($assets));
        $rate = null;
        foreach ($assets as $i => $asset) {
            $price = $quotes[$asset['symbol']]['price'] ?? null;
            $currency = $investments[$i]['currency'];
            if ($price !== null && $currency === 'MXN') {
                $rate ??= $this->market->usdMxn();
                $price = $rate !== null ? $price * $rate : null;
            } elseif ($currency !== 'USD') {
                $price = null; // sin tipo de cambio para otras monedas
            }
            if ($price !== null) {
                $investments[$i]['current_price'] = round($price, 6);
                $investments[$i]['day_change_pct'] = $quotes[$asset['symbol']]['change_pct'] ?? null;
            }
        }

        return $investments;
    }
}
