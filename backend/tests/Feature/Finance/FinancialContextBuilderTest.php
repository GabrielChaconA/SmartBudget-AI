<?php

namespace Tests\Feature\Finance;

use App\Models\User;
use App\Services\Finance\FinancialContextBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesLegacyTables;
use Tests\TestCase;

/** SBI-10: contexto financiero acotado y aislado por usuario. */
class FinancialContextBuilderTest extends TestCase
{
    use CreatesLegacyTables;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createLegacyTables();
        $this->travelTo('2026-12-21 12:00:00');
    }

    private function build(User $user): array
    {
        return app(FinancialContextBuilder::class)->build($user);
    }

    private function transaction(User $user, string $type, float $amount, string $date, ?string $description = null, ?int $category = null): void
    {
        DB::table('transactions')->insert([
            'user_id' => $user->id, 'type' => $type, 'amount' => $amount, 'date' => $date,
            'description' => $description, 'category_id' => $category,
        ]);
    }

    public function test_user_without_data(): void
    {
        $context = $this->build(User::factory()->create());

        $this->assertSame('MXN', $context['currency']);
        foreach (['monthly_income', 'month_expenses', 'average_month_expenses', 'withdrawals_30d', 'declared_debt'] as $key) {
            $this->assertNull($context[$key], $key);
        }
        foreach (['accounts', 'funds', 'subscriptions', 'budgets', 'goals', 'investments', 'recent_transactions', 'fund_movements'] as $key) {
            $this->assertSame([], $context[$key], $key);
        }
    }

    public function test_cash_flow_totals(): void
    {
        $user = User::factory()->create();
        $this->transaction($user, 'income', 20000, '2026-12-15');
        $this->transaction($user, 'expense', 1000, '2026-12-10');
        $this->transaction($user, 'expense', 500, '2026-12-11', 'Retiro de Dinero Libre');
        $this->transaction($user, 'expense', 4000, '2026-11-10');
        $this->transaction($user, 'expense', 6000, '2026-10-10');
        $this->transaction($user, 'expense', 9999, '2026-01-10'); // fuera del periodo
        $this->transaction($user, 'expense', 9999, '2027-01-10'); // futuro

        $context = $this->build($user);

        $this->assertEquals(20000, $context['month_income']);
        $this->assertEquals(1500, $context['month_expenses']);
        $this->assertEquals(5000, $context['average_month_expenses']);
        $this->assertEquals(500, $context['withdrawals_30d']);
        $this->assertCount(5, $context['recent_transactions']);
    }

    public function test_monthly_history_and_average_income(): void
    {
        $user = User::factory()->create();
        $this->transaction($user, 'income', 9000, '2026-11-15');
        $this->transaction($user, 'income', 7000, '2026-10-15');
        $this->transaction($user, 'expense', 300, '2026-10-20');
        $this->transaction($user, 'income', 100, '2026-07-05'); // en el historial, fuera del promedio
        $this->transaction($user, 'income', 999, '2026-06-05'); // fuera de ambos

        $context = $this->build($user);

        $this->assertEquals(8000, $context['average_month_income']);
        $this->assertSame(['2026-11', '2026-10', '2026-07'], array_column($context['monthly_history'], 'month'));
        $this->assertEquals([7000, 300], [$context['monthly_history'][1]['income'], $context['monthly_history'][1]['expenses']]);
    }

    public function test_added_money_is_recorded_as_income(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $this->postJson('/api/accounts/add-money', ['amount' => 1500])->assertOk();
        $this->postJson('/api/accounts/add-money', ['amount' => -200])->assertOk();

        $this->assertEquals([1500, 200], [$this->build($user)['month_income'], $this->build($user)['month_expenses']]);
    }

    public function test_fund_withdrawals_come_from_the_real_endpoint_history(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $fund = DB::table('funds')->insertGetId(['user_id' => $user->id, 'name' => "Viaje 'Mar'", 'balance' => 1000]);
        $this->putJson("/api/funds/{$fund}", ['balance' => 250.5])->assertOk();
        $this->putJson("/api/funds/{$fund}", ['balance' => 300])->assertOk();

        $context = $this->build($user);

        $this->assertEquals(749.5, $context['withdrawals_30d']);
        $this->assertCount(2, $context['fund_movements']);
        $withdrawal = collect($context['fund_movements'])->firstWhere('type', 'withdrawal');
        $this->assertSame(["Viaje 'Mar'", 749.5], [$withdrawal['fund'], $withdrawal['amount']]);
    }

    public function test_budgets_with_spent_amount(): void
    {
        $user = User::factory()->create();
        $category = DB::table('categories')->insertGetId(['name' => 'Comida', 'type' => 'expense']);
        DB::table('budgets')->insert([
            ['user_id' => $user->id, 'category_id' => $category, 'amount' => 3000, 'month' => '2026-12-01'],
            ['user_id' => $user->id, 'category_id' => $category, 'amount' => 9000, 'month' => '2026-11-01'],
        ]);
        $this->transaction($user, 'expense', 700, '2026-12-05', null, $category);

        $budgets = $this->build($user)['budgets'];

        $this->assertCount(1, $budgets);
        $this->assertEquals(['Comida', 3000, 700], array_values($budgets[0]));
    }

    public function test_sections_are_bounded(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 40; $i++) {
            DB::table('funds')->insert(['user_id' => $user->id, 'name' => "Caja {$i}", 'balance' => $i]);
            $this->transaction($user, 'expense', 1, '2026-12-01');
        }

        $context = $this->build($user);

        $this->assertCount(config('ai.context.max_items'), $context['funds']);
        $this->assertSame('Caja 39', $context['funds'][0]['name']);
        $this->assertCount(config('ai.context.max_transactions'), $context['recent_transactions']);
        $this->assertEquals(40, $context['month_expenses']); // el total no se recorta
    }

    public function test_never_includes_other_users_data(): void
    {
        [$user, $other] = User::factory()->count(2)->create();
        $category = DB::table('categories')->insertGetId(['name' => 'Ajena', 'type' => 'expense']);
        $id = ['user_id' => $other->id];
        DB::table('settings')->insert($id + ['monthly_income' => 777]);
        DB::table('accounts')->insert($id + ['name' => 'Ajena', 'type' => 'bank', 'balance' => 777]);
        DB::table('funds')->insert($id + ['name' => 'Ajena', 'balance' => 777]);
        DB::table('goals')->insert($id + ['name' => 'Ajena', 'target_amount' => 777]);
        DB::table('budgets')->insert($id + ['category_id' => $category, 'amount' => 777, 'month' => '2026-12-01']);
        DB::table('subscriptions')->insert($id + ['name' => 'Ajena', 'amount' => 777, 'billing_cycle' => 'monthly']);
        DB::table('investments')->insert($id + ['symbol' => 'AJENA', 'type' => 'stocks', 'quantity' => 777, 'average_price' => 1]);
        DB::table('notifications')->insert($id + ['type' => 'fund_update', 'title' => 'Dinero Retirado', 'message' => "Has retirado de \$777 la caja 'Ajena'.", 'created_at' => now()]);
        $this->transaction($other, 'expense', 777, '2026-12-01', 'Ajena');

        $json = json_encode($this->build($user));

        $this->assertStringNotContainsStringIgnoringCase('ajena', $json);
        $this->assertStringNotContainsString('777', $json);
    }

    public function test_user_endpoint_keeps_its_shape(): void
    {
        $user = User::factory()->create();
        DB::table('settings')->insert(['user_id' => $user->id, 'currency' => 'USD', 'monthly_income' => 100]);
        $category = DB::table('categories')->insertGetId(['name' => 'Súper', 'type' => 'expense', 'icon' => 'x']);
        $fund = DB::table('funds')->insertGetId(['user_id' => $user->id, 'name' => 'Comida', 'balance' => 10]);
        DB::table('fund_allocations')->insert(['fund_id' => $fund, 'category_id' => $category, 'amount' => 5]);
        Sanctum::actingAs($user);

        $this->getJson('/api/user')->assertOk()
            ->assertJsonPath('email', $user->email)
            ->assertJsonPath('currency', 'USD')
            ->assertJsonPath('monthlyIncome', 100)
            ->assertJsonPath('funds.0.allocations.0.category_name', 'Súper')
            ->assertJsonStructure(['id', 'name', 'accounts', 'goals', 'subscriptions', 'investments'])
            ->assertJsonMissingPath('settings');
    }
}
