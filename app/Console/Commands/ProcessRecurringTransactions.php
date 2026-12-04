<?php

namespace App\Console\Commands;

use App\Models\RecurringTransaction;
use App\Services\WalletBalanceService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class ProcessRecurringTransactions extends Command
{
    protected $signature = 'finance:process-recurring';

    protected $description = 'Process active due recurring transactions and update wallet balances';

    public function handle(WalletBalanceService $balanceService): int
    {
        $today = Carbon::today();
        $processedCount = 0;

        $items = RecurringTransaction::with('user')
            ->where('is_active', true)
            ->whereDate('next_run_date', '<=', $today->toDateString())
            ->get();

        foreach ($items as $recurring) {
            if (! $recurring->user || ! $recurring->user->is_active) {
                continue;
            }

            $runDate = Carbon::parse($recurring->next_run_date);

            // Safety cap of 12 catch-up iterations per command invocation
            $iterations = 0;
            while ($runDate->lte($today) && $iterations < 12) {
                if ($recurring->end_date && $runDate->gt(Carbon::parse($recurring->end_date))) {
                    $recurring->is_active = false;
                    break;
                }

                $balanceService->createTransaction(
                    user: $recurring->user,
                    attributes: [
                        'wallet_id' => $recurring->wallet_id,
                        'category_id' => $recurring->category_id,
                        'subcategory_id' => $recurring->subcategory_id,
                        'type' => $recurring->type,
                        'amount' => $recurring->amount,
                        'transaction_date' => $runDate->toDateString(),
                        'note' => "[Berulang] {$recurring->title}",
                        'is_recurring_generated' => true,
                    ],
                );

                $processedCount++;
                $iterations++;
                $runDate = $this->advanceDate($runDate, $recurring->frequency);
            }

            if ($recurring->end_date && $runDate->gt(Carbon::parse($recurring->end_date))) {
                $recurring->is_active = false;
            }

            $recurring->next_run_date = $runDate->toDateString();
            $recurring->last_run_at = now();
            $recurring->save();
        }

        $this->info("Processed {$processedCount} recurring transaction(s).");

        return self::SUCCESS;
    }

    private function advanceDate(Carbon $date, string $frequency): Carbon
    {
        return match ($frequency) {
            'daily' => $date->copy()->addDay(),
            'weekly' => $date->copy()->addWeek(),
            'monthly' => $date->copy()->addMonthNoOverflow(),
            'yearly' => $date->copy()->addYearNoOverflow(),
            default => $date->copy()->addMonthNoOverflow(),
        };
    }
}
