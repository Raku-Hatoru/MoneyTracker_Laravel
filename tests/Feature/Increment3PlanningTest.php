<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\BillReminder;
use App\Models\Budget;
use App\Models\Debt;
use App\Models\RecurringTransaction;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Increment3PlanningTest extends TestCase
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

    public function test_process_recurring_command_creates_transaction_updates_wallet_and_advances_next_run_date(): void
    {
        $bank = $this->user->wallets()->where('type', 'bank')->firstOrFail();
        $makan = $this->user->categories()->where('name', 'Makan')->firstOrFail();
        $initialBalance = $bank->current_balance;

        $recurring = RecurringTransaction::create([
            'user_id' => $this->user->id,
            'wallet_id' => $bank->id,
            'category_id' => $makan->id,
            'type' => 'expense',
            'amount' => 100000,
            'title' => 'Langganan Katering',
            'frequency' => 'monthly',
            'start_date' => now()->toDateString(),
            'next_run_date' => now()->toDateString(),
            'is_active' => true,
        ]);

        $this->artisan('finance:process-recurring')->assertExitCode(0);

        $bank->refresh();
        $recurring->refresh();

        $this->assertSame($initialBalance - 100000, $bank->current_balance);
        $this->assertTrue($recurring->next_run_date->gt(now()->startOfDay()));
        $this->assertNotNull($recurring->last_run_at);
        $this->assertDatabaseHas('transactions', [
            'user_id' => $this->user->id,
            'amount' => 100000,
            'is_recurring_generated' => true,
        ]);
    }

    public function test_budget_thresholds_75_90_100_trigger_fixed_alerts_and_notifications(): void
    {
        $cash = $this->user->wallets()->where('type', 'cash')->firstOrFail();
        $budgetCat = $this->user->categories()->create([
            'name' => 'Budget Uji',
            'type' => 'expense',
            'icon' => 'category',
            'color_hex' => '#B7102A',
        ]);

        $budgetRes = $this->withToken($this->token)->postJson('/api/v1/budgets', [
            'category_id' => $budgetCat->id,
            'period_month' => (int) now()->month,
            'period_year' => (int) now()->year,
            'limit_amount' => 100000,
        ])->assertCreated();

        $budgetId = $budgetRes->json('data.id');
        $today = now()->toDateString();

        // 75% threshold -> warning_75
        $this->withToken($this->token)->postJson('/api/v1/transactions', [
            'type' => 'expense',
            'amount' => 75000,
            'wallet_id' => $cash->id,
            'category_id' => $budgetCat->id,
            'transaction_date' => $today,
        ])->assertCreated();

        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $this->user->id,
            'type' => 'budget_warning_75',
        ]);

        // 90% threshold -> critical_90
        $this->withToken($this->token)->postJson('/api/v1/transactions', [
            'type' => 'expense',
            'amount' => 15000,
            'wallet_id' => $cash->id,
            'category_id' => $budgetCat->id,
            'transaction_date' => $today,
        ])->assertCreated();

        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $this->user->id,
            'type' => 'budget_critical_90',
        ]);

        // 100%+ threshold -> exceeded_100
        $this->withToken($this->token)->postJson('/api/v1/transactions', [
            'type' => 'expense',
            'amount' => 20000,
            'wallet_id' => $cash->id,
            'category_id' => $budgetCat->id,
            'transaction_date' => $today,
        ])->assertCreated();

        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $this->user->id,
            'type' => 'budget_exceeded_100',
        ]);

        $budget = Budget::findOrFail($budgetId);
        $this->assertTrue($budget->alerted_75 && $budget->alerted_90 && $budget->alerted_100);

        $this->withToken($this->token)
            ->getJson('/api/v1/budgets')
            ->assertOk();
    }

    public function test_savings_deposit_and_debt_mark_paid_never_mutate_wallet_balances(): void
    {
        $bankBefore = $this->user->wallets()->where('type', 'bank')->firstOrFail()->current_balance;
        $cashBefore = $this->user->wallets()->where('type', 'cash')->firstOrFail()->current_balance;

        $goal = $this->user->savingsGoals()->firstOrFail();
        $this->withToken($this->token)
            ->postJson("/api/v1/savings-goals/{$goal->id}/deposits", [
                'amount' => 500000,
                'deposit_date' => now()->toDateString(),
                'note' => 'Setoran mandiri',
            ])
            ->assertCreated()
            ->assertJsonPath('data.current_amount', 4000000);

        $debt = $this->user->debts()->firstOrFail();
        $this->withToken($this->token)
            ->patchJson("/api/v1/debts/{$debt->id}/mark-paid")
            ->assertOk()
            ->assertJsonPath('data.status', 'paid');

        $bankAfter = $this->user->wallets()->where('type', 'bank')->firstOrFail()->current_balance;
        $cashAfter = $this->user->wallets()->where('type', 'cash')->firstOrFail()->current_balance;

        $this->assertSame($bankBefore, $bankAfter);
        $this->assertSame($cashBefore, $cashAfter);
    }

    public function test_send_bill_reminders_command_and_mark_paid_monthly_rollover(): void
    {
        AppNotification::query()->delete();

        $this->artisan('finance:send-bill-reminders')->assertExitCode(0);

        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $this->user->id,
            'type' => 'bill_reminder',
        ]);
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $this->user->id,
            'type' => 'debt_reminder',
        ]);

        $bill = BillReminder::where('user_id', $this->user->id)
            ->where('is_recurring_monthly', true)
            ->firstOrFail();

        $this->withToken($this->token)
            ->patchJson("/api/v1/bill-reminders/{$bill->id}/mark-paid")
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('next_bill.status', 'pending');

        $notifRes = $this->withToken($this->token)
            ->getJson('/api/v1/notifications')
            ->assertOk();

        $notifId = $notifRes->json('data.0.id');
        $this->withToken($this->token)
            ->patchJson("/api/v1/notifications/{$notifId}/read")
            ->assertOk();
    }
}
