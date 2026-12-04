<?php

namespace App\Services\Analytics;

use App\Models\RecurringTransaction;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;

class CashflowProjectionService
{
    /**
     * Project end-of-month balance for the user (#11), strictly excluding transfers.
     *
     * @return array<string, mixed>
     */
    public function project(User $user, int $month, int $year): array
    {
        $currentBalance = (int) $user->wallets()->sum('current_balance');

        $targetMonthStart = Carbon::create($year, $month, 1)->startOfMonth();
        $targetMonthEnd = $targetMonthStart->copy()->endOfMonth();
        $today = Carbon::today();

        if ($targetMonthEnd->lt($today)) {
            $windowStart = $targetMonthEnd->copy()->addDay();
            $remainingDays = 0;
        } elseif ($targetMonthStart->gt($today)) {
            $windowStart = $targetMonthStart->copy();
            $remainingDays = $targetMonthStart->daysInMonth;
        } else {
            $windowStart = $today->copy();
            $remainingDays = max(0, $today->diffInDays($targetMonthEnd));
        }

        $expectedRemainingIncome = 0;
        $expectedRemainingRecurringExpense = 0;

        if ($windowStart->lte($targetMonthEnd)) {
            $activeRecurring = RecurringTransaction::where('user_id', $user->id)
                ->where('is_active', true)
                ->whereDate('next_run_date', '>=', $windowStart->toDateString())
                ->whereDate('next_run_date', '<=', $targetMonthEnd->toDateString())
                ->get(['type', 'amount']);

            $expectedRemainingIncome = (int) $activeRecurring->where('type', 'income')->sum('amount');
            $expectedRemainingRecurringExpense = (int) $activeRecurring->where('type', 'expense')->sum('amount');
        }

        // Daily variable expense average from non-recurring expenses over last 30 days
        $lookbackStart = $today->copy()->subDays(29)->toDateString();
        $nonRecurringExpenses30d = (int) Transaction::where('user_id', $user->id)
            ->where('type', Transaction::TYPE_EXPENSE)
            ->where('is_recurring_generated', false)
            ->whereBetween('transaction_date', [$lookbackStart, $today->toDateString()])
            ->sum('amount');

        $dailyVariableAvg = (int) round($nonRecurringExpenses30d / 30);
        $estimatedVariableExpense = $dailyVariableAvg * $remainingDays;

        $projectedEndBalance = $currentBalance
            + $expectedRemainingIncome
            - $expectedRemainingRecurringExpense
            - $estimatedVariableExpense;

        $status = match (true) {
            $projectedEndBalance < 0 => 'deficit',
            $projectedEndBalance < max(250000, (int) round($estimatedVariableExpense * 0.25)) => 'tight',
            default => 'surplus',
        };

        $message = match ($status) {
            'deficit' => 'Proyeksi saldo akhir bulan berpotensi defisit. Kurangi pengeluaran variabel atau tunda belanja non-primer.',
            'tight' => 'Proyeksi saldo akhir bulan menipis. Jaga pengeluaran harian agar tetap sesuai anggaran.',
            default => 'Proyeksi arus kas akhir bulan berada pada posisi surplus yang aman.',
        };

        return [
            'period' => ['month' => $month, 'year' => $year],
            'remaining_days' => $remainingDays,
            'current_balance' => $currentBalance,
            'expected_remaining_income' => $expectedRemainingIncome,
            'expected_remaining_recurring_expense' => $expectedRemainingRecurringExpense,
            'daily_variable_avg' => $dailyVariableAvg,
            'estimated_variable_expense' => $estimatedVariableExpense,
            'projected_end_of_month_balance' => $projectedEndBalance,
            'status' => $status,
            'message' => $message,
        ];
    }
}
