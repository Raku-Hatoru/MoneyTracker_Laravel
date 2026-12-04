<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\User;
use App\Services\WalletBalanceService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Increment4AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->user = User::where('email', 'user@bauhausfin.test')->firstOrFail();
        $this->token = $this->user->createToken('test')->plainTextToken;
    }

    public function test_dashboard_excludes_transfers_and_returns_6_month_trend_and_category_shares(): void
    {
        $month = (int) now()->month;
        $year = (int) now()->year;

        $res = $this->withToken($this->token)
            ->getJson("/api/v1/dashboard?month={$month}&year={$year}")
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'period' => ['month', 'year'],
                    'total_balance',
                    'wallets',
                    'summary' => ['total_income', 'total_expense', 'net_cashflow'],
                    'monthly_trend',
                    'category_breakdown',
                    'critical_budgets',
                    'upcoming_bills',
                    'recent_transactions',
                ],
            ]);

        $this->assertCount(6, $res->json('data.monthly_trend'));
        $this->assertSame(9999000, $res->json('data.total_balance'));

        // Transfer of 1,000,000 in seeder must NOT inflate income or expense
        $totalExpenseAcrossTrend = collect($res->json('data.monthly_trend'))->sum('expense');
        $this->assertSame(2501000, $totalExpenseAcrossTrend);
    }

    public function test_monthly_and_yearly_reports_handle_zero_previous_period_safely(): void
    {
        $month = (int) now()->month;
        $year = (int) now()->year;

        // Clear all transactions and insert deterministic data in current month only (previous month = 0)
        Transaction::query()->delete();
        $bank = $this->user->wallets()->where('type', 'bank')->firstOrFail();
        $cash = $this->user->wallets()->where('type', 'cash')->firstOrFail();
        $gaji = $this->user->categories()->where('name', 'Gaji')->firstOrFail();
        $makan = $this->user->categories()->where('name', 'Makan')->firstOrFail();

        $balanceService = app(WalletBalanceService::class);
        $balanceService->createTransaction($this->user, [
            'wallet_id' => $bank->id,
            'category_id' => $gaji->id,
            'type' => 'income',
            'amount' => 3000000,
            'transaction_date' => now()->startOfMonth()->toDateString(),
        ]);
        $balanceService->createTransaction($this->user, [
            'wallet_id' => $bank->id,
            'destination_wallet_id' => $cash->id,
            'type' => 'transfer',
            'amount' => 1000000,
            'transaction_date' => now()->startOfMonth()->toDateString(),
        ]);
        $balanceService->createTransaction($this->user, [
            'wallet_id' => $cash->id,
            'category_id' => $makan->id,
            'type' => 'expense',
            'amount' => 300000,
            'transaction_date' => now()->startOfMonth()->toDateString(),
        ]);

        $monthly = $this->withToken($this->token)
            ->getJson("/api/v1/reports/monthly?month={$month}&year={$year}")
            ->assertOk()
            ->assertJsonPath('data.summary.total_income', 3000000)
            ->assertJsonPath('data.summary.total_expense', 300000)
            ->assertJsonPath('data.summary.net_cashflow', 2700000)
            ->assertJsonPath('data.comparison.expense.previous', 0)
            ->assertJsonPath('data.comparison.expense.delta_percent', null);

        $this->assertCount(1, $monthly->json('data.top_categories'));

        $yearly = $this->withToken($this->token)
            ->getJson("/api/v1/reports/yearly?year={$year}")
            ->assertOk()
            ->assertJsonPath('data.summary.total_income', 3000000)
            ->assertJsonPath('data.summary.total_expense', 300000)
            ->assertJsonPath('data.comparison.income.delta_percent', null);

        $this->assertCount(12, $yearly->json('data.monthly_breakdown'));
        $this->assertNotNull($yearly->json('data.most_wasteful_month'));
        $this->assertNotNull($yearly->json('data.most_thrifty_month'));
    }

    public function test_calendar_heatmap_and_day_patterns_exclude_transfers(): void
    {
        $month = (int) now()->month;
        $year = (int) now()->year;

        $heatmap = $this->withToken($this->token)
            ->getJson("/api/v1/analytics/calendar-heatmap?month={$month}&year={$year}")
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'period' => ['month', 'year', 'first_weekday', 'days_in_month'],
                    'max_daily_expense',
                    'total_expense',
                    'days',
                    'weekday_patterns',
                    'highest_spend_day',
                    'weekend_vs_weekday' => ['weekday_total', 'weekday_avg', 'weekend_total', 'weekend_avg'],
                    'month_phases' => ['early', 'mid', 'late'],
                ],
            ]);

        $this->assertCount(7, $heatmap->json('data.weekday_patterns'));
        // Verify seeder's 1,000,000 transfer is excluded from monthly expense total
        $expectedMonthlyExpense = (int) Transaction::where('user_id', $this->user->id)
            ->where('type', 'expense')
            ->whereYear('transaction_date', $year)
            ->whereMonth('transaction_date', $month)
            ->sum('amount');
        $this->assertSame($expectedMonthlyExpense, $heatmap->json('data.total_expense'));
    }
}
