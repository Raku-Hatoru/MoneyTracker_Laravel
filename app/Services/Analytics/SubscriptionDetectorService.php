<?php

namespace App\Services\Analytics;

use App\Models\DismissedSubscriptionSuggestion;
use App\Models\RecurringTransaction;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;

class SubscriptionDetectorService
{
    /**
     * Detect candidate subscriptions from last 180 days (#15) not yet tracked as active recurring.
     *
     * @return array<string, mixed>
     */
    public function detect(User $user): array
    {
        $today = Carbon::today();
        $window180 = $today->copy()->subDays(180)->toDateString();

        $activeRecurring = RecurringTransaction::where('user_id', $user->id)
            ->where('is_active', true)
            ->where('type', 'expense')
            ->get();

        $activeMonthlySubscriptionCost = (int) round($activeRecurring->sum(function (RecurringTransaction $r): float {
            return match ($r->frequency) {
                'daily' => $r->amount * 30,
                'weekly' => $r->amount * 4,
                'monthly' => (float) $r->amount,
                'yearly' => $r->amount / 12,
                default => (float) $r->amount,
            };
        }));

        $dismissedSignatures = DismissedSubscriptionSuggestion::where('user_id', $user->id)
            ->pluck('signature')
            ->all();

        $expenses = Transaction::with(['category', 'wallet'])
            ->where('user_id', $user->id)
            ->where('type', Transaction::TYPE_EXPENSE)
            ->where('is_recurring_generated', false)
            ->whereNotNull('category_id')
            ->whereBetween('transaction_date', [$window180, $today->toDateString()])
            ->orderBy('transaction_date')
            ->get();

        $groups = [];
        foreach ($expenses as $tx) {
            $normalizedNote = $this->normalizeTitle($tx->note ?: ($tx->category?->name ?? 'langganan'));
            $signature = "{$tx->category_id}|{$normalizedNote}";

            if (in_array($signature, $dismissedSignatures, true)) {
                continue;
            }

            $groups[$signature]['transactions'][] = $tx;
            $groups[$signature]['title'] = $tx->note ? trim($tx->note) : ($tx->category?->name ?? 'Langganan');
            $groups[$signature]['category'] = $tx->category;
            $groups[$signature]['wallet_id'] = $tx->wallet_id;
        }

        $candidates = [];
        $candidateMonthlyCost = 0;

        foreach ($groups as $signature => $group) {
            /** @var list<Transaction> $txs */
            $txs = $group['transactions'];
            $count = count($txs);
            if ($count < 2) {
                continue;
            }

            // Check amount tolerance <= 5% of mean
            $amounts = array_map(fn (Transaction $t) => (int) $t->amount, $txs);
            $meanAmount = array_sum($amounts) / $count;
            if ($meanAmount <= 0) {
                continue;
            }

            $withinTolerance = true;
            foreach ($amounts as $amt) {
                if ((abs($amt - $meanAmount) / $meanAmount) > 0.05) {
                    $withinTolerance = false;
                    break;
                }
            }
            if (! $withinTolerance) {
                continue;
            }

            // Check interval consistency: all consecutive gaps 6-8 days (weekly) or 27-33 days (monthly)
            $gaps = [];
            for ($i = 1; $i < $count; $i++) {
                $prev = Carbon::parse($txs[$i - 1]->transaction_date);
                $curr = Carbon::parse($txs[$i]->transaction_date);
                $gaps[] = $prev->diffInDays($curr);
            }

            $allWeekly = collect($gaps)->every(fn (int $g) => $g >= 6 && $g <= 8);
            $allMonthly = collect($gaps)->every(fn (int $g) => $g >= 27 && $g <= 33);

            if (! $allWeekly && ! $allMonthly) {
                continue;
            }

            $interval = $allWeekly ? 'weekly' : 'monthly';
            $estimatedAmount = (int) round($meanAmount);
            $categoryId = (int) $txs[0]->category_id;

            // Skip if already matched by an active recurring expense
            $alreadyTracked = $activeRecurring->contains(function (RecurringTransaction $r) use ($categoryId, $estimatedAmount, $interval): bool {
                if ((int) $r->category_id !== $categoryId || $r->frequency !== $interval) {
                    return false;
                }

                return (abs($r->amount - $estimatedAmount) / max(1, $r->amount)) <= 0.05;
            });

            if ($alreadyTracked) {
                continue;
            }

            $lastTx = end($txs);
            $lastDate = Carbon::parse($lastTx->transaction_date);
            $nextExpectedDate = $interval === 'weekly'
                ? $lastDate->copy()->addWeek()
                : $lastDate->copy()->addMonthNoOverflow();

            while ($nextExpectedDate->lt($today)) {
                $nextExpectedDate = $interval === 'weekly'
                    ? $nextExpectedDate->addWeek()
                    : $nextExpectedDate->addMonthNoOverflow();
            }

            $candidateMonthlyCost += $interval === 'weekly' ? $estimatedAmount * 4 : $estimatedAmount;

            $candidates[] = [
                'signature' => $signature,
                'title' => $group['title'],
                'wallet_id' => (int) $group['wallet_id'],
                'category_id' => $categoryId,
                'category_name' => $group['category']?->name ?? 'Tagihan',
                'category_color_hex' => $group['category']?->color_hex ?? '#465B8B',
                'estimated_amount' => $estimatedAmount,
                'interval' => $interval,
                'occurrences' => $count,
                'last_date' => $lastDate->toDateString(),
                'next_expected_date' => $nextExpectedDate->toDateString(),
            ];
        }

        return [
            'active_monthly_subscription_cost' => $activeMonthlySubscriptionCost,
            'candidate_monthly_subscription_cost' => $candidateMonthlyCost,
            'total_estimated_monthly_subscription_cost' => $activeMonthlySubscriptionCost + $candidateMonthlyCost,
            'candidates' => $candidates,
            'message' => count($candidates) === 0
                ? 'Tidak ada kandidat langganan baru yang terdeteksi dari riwayat transaksi.'
                : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function confirmCandidate(User $user, array $data): RecurringTransaction
    {
        $recurring = RecurringTransaction::create([
            'user_id' => $user->id,
            'wallet_id' => $data['wallet_id'],
            'category_id' => $data['category_id'],
            'type' => 'expense',
            'amount' => (int) $data['amount'],
            'title' => $data['title'],
            'frequency' => $data['frequency'],
            'start_date' => $data['next_run_date'],
            'next_run_date' => $data['next_run_date'],
            'is_active' => true,
        ]);

        if (! empty($data['signature'])) {
            $this->dismissCandidate($user, (string) $data['signature']);
        }

        return $recurring->load(['wallet', 'category']);
    }

    public function dismissCandidate(User $user, string $signature): void
    {
        DismissedSubscriptionSuggestion::firstOrCreate([
            'user_id' => $user->id,
            'signature' => mb_substr(trim($signature), 0, 191),
        ]);
    }

    private function normalizeTitle(string $raw): string
    {
        $clean = mb_strtolower(trim($raw));
        $clean = (string) preg_replace('/[^a-z0-9\s]/', '', $clean);
        $clean = (string) preg_replace('/\s+/', ' ', $clean);

        return trim($clean);
    }
}
