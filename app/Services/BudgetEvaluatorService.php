<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;

class BudgetEvaluatorService
{
    public function __construct(
        private readonly FcmNotificationService $fcmService,
    ) {}

    public function evaluateForExpense(User $user, int $categoryId, string $transactionDate): void
    {
        $date = Carbon::parse($transactionDate);
        $month = (int) $date->month;
        $year = (int) $date->year;

        $budget = Budget::with('category')
            ->where('user_id', $user->id)
            ->where('category_id', $categoryId)
            ->where('period_month', $month)
            ->where('period_year', $year)
            ->first();

        if (! $budget || $budget->limit_amount <= 0) {
            return;
        }

        $spent = $this->calculateSpent($user->id, $categoryId, $month, $year);
        $percentage = ($spent / $budget->limit_amount) * 100;
        $categoryName = $budget->category?->name ?? 'Kategori';
        $spentFormatted = 'Rp '.number_format($spent, 0, ',', '.');
        $limitFormatted = 'Rp '.number_format($budget->limit_amount, 0, ',', '.');

        if ($percentage >= 100 && ! $budget->alerted_100) {
            $budget->update([
                'alerted_75' => true,
                'alerted_90' => true,
                'alerted_100' => true,
            ]);

            $this->fcmService->sendToUser(
                user: $user,
                type: 'budget_exceeded_100',
                title: "Anggaran {$categoryName} Melewati Batas!",
                body: "Pengeluaran {$spentFormatted} telah mencapai >= 100% dari batas {$limitFormatted}.",
                data: ['budget_id' => $budget->id, 'category_id' => $categoryId, 'threshold' => 100],
            );

            return;
        }

        if ($percentage >= 90 && ! $budget->alerted_90) {
            $budget->update([
                'alerted_75' => true,
                'alerted_90' => true,
            ]);

            $this->fcmService->sendToUser(
                user: $user,
                type: 'budget_critical_90',
                title: "Anggaran {$categoryName} Kritis (90%)",
                body: "Pengeluaran {$spentFormatted} sudah mencapai 90% dari batas {$limitFormatted}.",
                data: ['budget_id' => $budget->id, 'category_id' => $categoryId, 'threshold' => 90],
            );

            return;
        }

        if ($percentage >= 75 && ! $budget->alerted_75) {
            $budget->update([
                'alerted_75' => true,
            ]);

            $this->fcmService->sendToUser(
                user: $user,
                type: 'budget_warning_75',
                title: "Anggaran {$categoryName} Waspada (75%)",
                body: "Pengeluaran {$spentFormatted} sudah melewati 75% dari batas {$limitFormatted}.",
                data: ['budget_id' => $budget->id, 'category_id' => $categoryId, 'threshold' => 75],
            );
        }
    }

    public function calculateSpent(int $userId, int $categoryId, int $month, int $year): int
    {
        return (int) Transaction::where('user_id', $userId)
            ->where('type', Transaction::TYPE_EXPENSE)
            ->where('category_id', $categoryId)
            ->whereYear('transaction_date', $year)
            ->whereMonth('transaction_date', $month)
            ->sum('amount');
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeBudget(Budget $budget, int $spent): array
    {
        $limit = (int) $budget->limit_amount;
        $percentage = $limit > 0 ? round(($spent / $limit) * 100, 1) : 0.0;

        $alertLevel = match (true) {
            $percentage >= 100 => 'exceeded_100',
            $percentage >= 90 => 'critical_90',
            $percentage >= 75 => 'warning_75',
            default => 'safe',
        };

        return [
            'id' => $budget->id,
            'user_id' => $budget->user_id,
            'category_id' => $budget->category_id,
            'category' => $budget->category,
            'period_month' => $budget->period_month,
            'period_year' => $budget->period_year,
            'limit_amount' => $limit,
            'spent_amount' => $spent,
            'remaining_amount' => $limit - $spent,
            'percentage' => $percentage,
            'alert_level' => $alertLevel,
            'alerted_75' => (bool) $budget->alerted_75,
            'alerted_90' => (bool) $budget->alerted_90,
            'alerted_100' => (bool) $budget->alerted_100,
        ];
    }
}
