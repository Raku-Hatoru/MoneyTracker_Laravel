<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\UserProvisioningService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Increment5AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_analytics_overview_computes_all_7_engines_accurately_after_seeding(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::where('email', 'user@bauhausfin.test')->firstOrFail();
        $token = $user->createToken('test')->plainTextToken;

        $res = $this->withToken($token)
            ->getJson('/api/v1/analytics/overview')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'period' => ['month', 'year'],
                    'cashflow_projection' => [
                        'current_balance',
                        'expected_remaining_income',
                        'expected_remaining_recurring_expense',
                        'estimated_variable_expense',
                        'projected_end_of_month_balance',
                        'status',
                    ],
                    'anomalies' => ['min_transactions_required', 'eligible_categories_count', 'anomalies'],
                    'small_expenses' => ['q1_threshold', 'items', 'monthly_grand_total', 'annual_projected_grand_total'],
                    'subscriptions' => ['active_monthly_subscription_cost', 'total_estimated_monthly_subscription_cost', 'candidates'],
                    'health_score' => ['total_score', 'predicate', 'ratios', 'pillars', 'factors_boosting', 'factors_dragging'],
                    'insights',
                ],
            ]);

        // #12 Z-Score: Makan has 11 txs with 650,000 outlier -> detected
        $anomalies = $res->json('data.anomalies.anomalies');
        $this->assertNotEmpty($anomalies);
        $this->assertSame(650000, $anomalies[0]['amount']);
        $this->assertGreaterThan(2.0, $anomalies[0]['z_score']);

        // #13 Latte Factor: Q1 > 0 and recurring small items found
        $this->assertGreaterThan(0, $res->json('data.small_expenses.q1_threshold'));
        $this->assertGreaterThan(0, $res->json('data.small_expenses.monthly_grand_total'));
        $this->assertSame(
            $res->json('data.small_expenses.monthly_grand_total') * 12,
            $res->json('data.small_expenses.annual_projected_grand_total'),
        );

        // #15 Subscription candidate: Cloud Storage Pro detected
        $candidates = $res->json('data.subscriptions.candidates');
        $this->assertNotEmpty($candidates);
        $this->assertSame('Cloud Storage Pro', $candidates[0]['title']);
        $this->assertSame('monthly', $candidates[0]['interval']);

        // #16 & #17 Health Score: 0..100 with 4 pillars
        $score = $res->json('data.health_score.total_score');
        $this->assertGreaterThanOrEqual(0, $score);
        $this->assertLessThanOrEqual(100, $score);
        $this->assertCount(4, $res->json('data.health_score.pillars'));

        // #18 Insights: >= 8 contextual Indonesian rules triggered from seeded dataset
        $insights = $res->json('data.insights');
        $this->assertGreaterThanOrEqual(8, count($insights));

        // Confirm candidate subscription creates active RecurringTransaction & removes from candidates
        $cand = $candidates[0];
        $this->withToken($token)
            ->postJson('/api/v1/analytics/subscriptions/confirm', [
                'signature' => $cand['signature'],
                'title' => $cand['title'],
                'wallet_id' => $cand['wallet_id'],
                'category_id' => $cand['category_id'],
                'amount' => $cand['estimated_amount'],
                'frequency' => $cand['interval'],
                'next_run_date' => $cand['next_expected_date'],
            ])
            ->assertCreated();

        $this->assertDatabaseHas('recurring_transactions', [
            'user_id' => $user->id,
            'title' => 'Cloud Storage Pro',
            'amount' => 99000,
        ]);

        $afterConfirm = $this->withToken($token)
            ->getJson('/api/v1/analytics/subscriptions')
            ->assertOk();
        $this->assertCount(0, $afterConfirm->json('data.candidates'));
    }

    public function test_analytics_handles_brand_new_empty_user_gracefully_without_errors(): void
    {
        $newUser = User::create([
            'name' => 'Empty User',
            'email' => 'empty@bauhausfin.test',
            'password' => 'password123',
            'role' => 'user',
            'is_active' => true,
        ]);
        app(UserProvisioningService::class)->provisionDefaults($newUser);
        $token = $newUser->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/analytics/overview')
            ->assertOk()
            ->assertJsonPath('data.anomalies.eligible_categories_count', 0)
            ->assertJsonPath('data.small_expenses.insufficient_data', true)
            ->assertJsonPath('data.subscriptions.candidates', []);
    }
}
