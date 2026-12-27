<?php

namespace App\Services\Finance;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Única fuente de los datos financieros de un usuario (GET /api/user y la IA).
 *
 * Solo lee, y todas las consultas filtran por el usuario recibido. El contexto para la IA
 * está acotado (config/ai.php) y no incluye nombre, correo, IDs ni notas.
 */
class FinancialContextBuilder
{
    private const WITHDRAWAL_DESCRIPTION = 'Retiro de Dinero Libre';

    /**
     * Registros completos del usuario, como los consume el frontend.
     *
     * @return array{settings: ?stdClass, accounts: Collection, goals: Collection, funds: Collection, subscriptions: Collection, investments: Collection}
     */
    public function records(User $user): array
    {
        $of = fn (string $table) => DB::table($table)->where('user_id', $user->id);

        $funds = $of('funds')->get();
        $allocations = DB::table('fund_allocations')
            ->join('categories', 'fund_allocations.category_id', '=', 'categories.id')
            ->select('fund_allocations.*', 'categories.name as category_name', 'categories.icon as category_icon')
            ->whereIn('fund_allocations.fund_id', $funds->pluck('id'))
            ->get()
            ->groupBy('fund_id');
        foreach ($funds as $fund) {
            $fund->allocations = $allocations->get($fund->id, collect())->values()->toArray();
        }

        return [
            'settings' => $of('settings')->first(),
            'accounts' => $of('accounts')->get(),
            'goals' => $of('goals')->get(),
            'funds' => $funds,
            'subscriptions' => $of('subscriptions')->get(),
            'investments' => $of('investments')->get(),
        ];
    }

    /**
     * Resumen acotado para el servicio de IA (FinancialContext en ai-service).
     *
     * @return array<string, mixed>
     */
    public function build(User $user): array
    {
        $r = $this->records($user);
        $limit = config('ai.context.max_items');
        $movements = $this->fundMovements($user);

        return [
            'as_of' => now()->toDateString(),
            'currency' => $r['settings']->currency ?? 'MXN',
            'monthly_income' => $this->positive($r['settings']->monthly_income ?? null),
            'payday' => $r['settings']->payday ?? null,
            'declared_debt' => $this->positive($r['settings']->declared_debt ?? null),
            ...$this->cashFlow($user, $movements),
            'accounts' => $r['accounts']->sortByDesc(fn ($a) => abs((float) $a->balance))->take($limit)
                ->map(fn ($a) => ['name' => $a->name, 'type' => $a->type, 'balance' => $a->balance, 'currency' => $a->currency])
                ->values()->all(),
            'funds' => $r['funds']->sortByDesc('balance')->take($limit)
                ->map(fn ($f) => [
                    'name' => $f->name,
                    'balance' => $f->balance ?? 0,
                    'categories' => array_slice(array_column($f->allocations, 'category_name'), 0, $limit),
                ])->values()->all(),
            'subscriptions' => $r['subscriptions']->sortBy('next_billing_date')->take($limit)
                ->map(fn ($s) => [
                    'name' => $s->name,
                    'amount' => $s->amount,
                    'billing_cycle' => $s->billing_cycle,
                    'next_billing_date' => $s->next_billing_date ? Carbon::parse($s->next_billing_date)->toDateString() : null,
                ])->values()->all(),
            'budgets' => $this->budgets($user, $limit),
            'goals' => $r['goals']->where('status', '!=', 'completed')->take($limit)
                ->map(fn ($g) => [
                    'name' => $g->name,
                    'target_amount' => $g->target_amount,
                    'current_amount' => $g->current_amount ?? 0,
                    'deadline' => $g->deadline ? Carbon::parse($g->deadline)->toDateString() : null,
                    'status' => $g->status,
                ])->values()->all(),
            'investments' => $r['investments']->take($limit)
                ->map(fn ($i) => [
                    'symbol' => $i->symbol,
                    'type' => $i->type,
                    'quantity' => (string) $i->quantity,
                    'average_price' => (string) $i->average_price,
                    'currency' => $i->currency ?? 'MXN',
                ])->values()->all(),
            'recent_transactions' => $this->recentTransactions($user),
            'fund_movements' => $movements->take(config('ai.context.max_fund_movements'))->values()->all(),
        ];
    }

    /**
     * Totales calculados sobre todos los movimientos, no solo sobre los que caben en el contexto.
     *
     * @param  Collection<int, array<string, mixed>>  $movements
     * @return array<string, mixed>
     */
    private function cashFlow(User $user, Collection $movements): array
    {
        $months = config('ai.context.average_months');
        $historyMonths = config('ai.context.history_months');
        $monthStart = now()->startOfMonth();
        $rows = DB::table('transactions')
            ->where('user_id', $user->id)
            ->whereIn('type', ['income', 'expense'])
            ->where('date', '>=', $monthStart->copy()->subMonths($historyMonths - 1))
            ->where('date', '<=', now())
            ->get(['type', 'amount', 'date', 'description']);

        $sum = fn (Collection $items) => round((float) $items->sum(fn ($t) => (float) $t->amount), 2);
        $current = $rows->filter(fn ($t) => Carbon::parse($t->date)->gte($monthStart));
        $month = fn ($item) => Carbon::parse(data_get($item, 'date'))->format('Y-m');
        // Promedios solo de meses completos que tienen registros de ese tipo.
        $averageFrom = $monthStart->copy()->subMonths($months);
        $average = function (string $type) use ($rows, $averageFrom, $monthStart, $month, $sum) {
            $totals = $rows->where('type', $type)
                ->filter(fn ($t) => Carbon::parse($t->date)->between($averageFrom, $monthStart->copy()->subSecond()))
                ->groupBy($month)->map($sum);

            return $totals->isEmpty() ? null : round($totals->avg(), 2);
        };

        $since = now()->subDays(30);
        $withdrawn = $sum($rows->filter(
            fn ($t) => $t->description === self::WITHDRAWAL_DESCRIPTION && Carbon::parse($t->date)->gte($since)
        )) + $movements->filter(
            fn ($m) => $m['type'] === 'withdrawal' && Carbon::parse($m['date'])->gte($since)
        )->sum('amount');

        return [
            'month_income' => $sum($current->where('type', 'income')) ?: null,
            'month_expenses' => $sum($current->where('type', 'expense')) ?: null,
            'average_month_expenses' => $average('expense'),
            'average_month_income' => $average('income'),
            'withdrawals_30d' => $withdrawn > 0 ? round($withdrawn, 2) : null,
            'monthly_history' => $this->monthlyHistory($rows->groupBy($month), $movements->groupBy($month), $historyMonths),
        ];
    }

    /**
     * Totales por mes, del más reciente al más antiguo; solo meses con movimientos.
     *
     * @return array<int, array<string, mixed>>
     */
    private function monthlyHistory(Collection $transactions, Collection $movements, int $months): array
    {
        $total = fn (?Collection $items, string $type) => round((float) collect($items)->where('type', $type)->sum(fn ($i) => (float) data_get($i, 'amount')), 2);

        return $transactions->keys()->merge($movements->keys())->unique()->sortDesc()->take($months)
            ->map(fn (string $month) => [
                'month' => $month,
                'income' => $total($transactions->get($month), 'income'),
                'expenses' => $total($transactions->get($month), 'expense'),
                'fund_deposits' => $total($movements->get($month), 'deposit'),
                'fund_withdrawals' => $total($movements->get($month), 'withdrawal'),
            ])->values()->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function recentTransactions(User $user): array
    {
        return DB::table('transactions')
            ->leftJoin('categories', 'transactions.category_id', '=', 'categories.id')
            ->where('transactions.user_id', $user->id)
            ->where('transactions.date', '>=', now()->subDays(config('ai.context.transactions_days')))
            ->where('transactions.date', '<=', now())
            ->orderByDesc('transactions.date')
            ->limit(config('ai.context.max_transactions'))
            ->get(['transactions.date', 'transactions.type', 'transactions.amount', 'transactions.description', 'categories.name as category'])
            ->map(fn ($t) => [
                'date' => Carbon::parse($t->date)->toDateString(),
                'type' => $t->type,
                'amount' => $t->amount,
                'category' => $t->category,
                'description' => $t->description,
            ])->all();
    }

    /**
     * Los depósitos y retiros de cajas solo quedan registrados como notificaciones.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function fundMovements(User $user): Collection
    {
        return DB::table('notifications')
            ->where('user_id', $user->id)
            ->where('type', 'fund_update')
            ->where('created_at', '>=', now()->subDays(config('ai.context.transactions_days')))
            ->orderByDesc('created_at')
            ->limit(200)
            ->get(['title', 'message', 'created_at'])
            ->map(function ($n) {
                if (preg_match("/\\$([\\d.]+) la caja '(.*)'\\.$/us", $n->message, $m) !== 1) {
                    return null;
                }

                return [
                    'date' => Carbon::parse($n->created_at)->toDateString(),
                    'type' => $n->title === 'Dinero Retirado' ? 'withdrawal' : 'deposit',
                    'amount' => (float) $m[1],
                    'fund' => $m[2],
                ];
            })->filter()->values();
    }

    /** @return array<int, array<string, mixed>> */
    private function budgets(User $user, int $limit): array
    {
        $start = now()->startOfMonth();
        $budgets = DB::table('budgets')
            ->join('categories', 'budgets.category_id', '=', 'categories.id')
            ->where('budgets.user_id', $user->id)
            ->whereBetween('budgets.month', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])
            ->limit($limit)
            ->get(['budgets.category_id', 'budgets.amount', 'categories.name']);
        if ($budgets->isEmpty()) {
            return [];
        }

        $spent = DB::table('transactions')
            ->where('user_id', $user->id)
            ->where('type', 'expense')
            ->whereIn('category_id', $budgets->pluck('category_id'))
            ->where('date', '>=', $start)
            ->groupBy('category_id')
            ->selectRaw('category_id, SUM(amount) as total')
            ->pluck('total', 'category_id');

        return $budgets->map(fn ($b) => [
            'category' => $b->name,
            'amount' => $b->amount,
            'spent' => $spent[$b->category_id] ?? 0,
        ])->all();
    }

    private function positive(mixed $value): mixed
    {
        return is_numeric($value) && $value > 0 ? $value : null;
    }
}
