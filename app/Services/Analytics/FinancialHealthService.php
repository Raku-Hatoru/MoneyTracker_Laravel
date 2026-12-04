<?php

namespace App\Services\Analytics;

use App\Models\Budget;
use App\Models\Debt;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BudgetEvaluatorService;
use Illuminate\Support\Carbon;

class FinancialHealthService
{
    public function __construct(
        private readonly BudgetEvaluatorService $budgetEvaluator,
    ) {}

    /**
     * Compute 4 core financial ratios (#16) and 0-100 Financial Health Score (#17).
     *
     * @return array<string, mixed>
     */
    public function evaluate(User $user, int $month, int $year): array
    {
        $periodStart = Carbon::create($year, $month, 1)->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();

        $totals = Transaction::where('user_id', $user->id)
            ->whereBetween('transaction_date', [$periodStart->toDateString(), $periodEnd->toDateString()])
            ->whereIn('type', [Transaction::TYPE_INCOME, Transaction::TYPE_EXPENSE])
            ->selectRaw("
                COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) AS income,
                COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS expense
            ")
            ->first();

        $income = (int) ($totals?->income ?? 0);
        $expense = (int) ($totals?->expense ?? 0);
        $usedFallback3m = false;

        // Fallback to 3-month average if selected month has no income recorded yet
        if ($income <= 0) {
            $fallbackStart = $periodStart->copy()->subMonthsNoOverflow(2)->startOfMonth();
            $avgRows = Transaction::where('user_id', $user->id)
                ->whereBetween('transaction_date', [$fallbackStart->toDateString(), $periodEnd->toDateString()])
                ->whereIn('type', [Transaction::TYPE_INCOME, Transaction::TYPE_EXPENSE])
                ->get(['type', 'amount', 'transaction_date'])
                ->groupBy(fn (Transaction $t) => Carbon::parse($t->transaction_date)->format('Y-m'));

            $activeMonths = max(1, $avgRows->count());
            $sumInc = (int) $avgRows->flatten()->where('type', Transaction::TYPE_INCOME)->sum('amount');
            $sumExp = (int) $avgRows->flatten()->where('type', Transaction::TYPE_EXPENSE)->sum('amount');

            if ($sumInc > 0) {
                $income = (int) round($sumInc / $activeMonths);
                $expense = (int) round($sumExp / $activeMonths);
                $usedFallback3m = true;
            }
        }

        // Pillar 1: Tingkat Tabungan (30 points; >= 20% = 30 pts)
        $savingsRate = $income > 0 ? round((($income - $expense) / $income) * 100, 1) : 0.0;
        $savingsScore = match (true) {
            $savingsRate >= 20.0 => 30.0,
            $savingsRate <= 0.0 => 0.0,
            default => round(($savingsRate / 20.0) * 30.0, 1),
        };

        // Pillar 2: Dana Darurat dalam Bulan (25 points; >= 6 months = 25 pts)
        $walletsTotal = (int) $user->wallets()->sum('current_balance');
        $savingsGoalsTotal = (int) $user->savingsGoals()->sum('current_amount');
        $emergencyFundTotal = $walletsTotal + $savingsGoalsTotal;

        $lookback3mStart = $periodStart->copy()->subMonthsNoOverflow(2)->startOfMonth();
        $exp3m = Transaction::where('user_id', $user->id)
            ->where('type', Transaction::TYPE_EXPENSE)
            ->whereBetween('transaction_date', [$lookback3mStart->toDateString(), $periodEnd->toDateString()])
            ->get(['amount', 'transaction_date']);

        $expMonthsCount = max(1, $exp3m->groupBy(fn (Transaction $t) => Carbon::parse($t->transaction_date)->format('Y-m'))->count());
        $avgMonthlyExpense = (int) round($exp3m->sum('amount') / $expMonthsCount);

        $emergencyMonths = $avgMonthlyExpense > 0
            ? round($emergencyFundTotal / $avgMonthlyExpense, 1)
            : ($emergencyFundTotal > 0 ? 6.0 : 0.0);

        $emergencyScore = match (true) {
            $emergencyMonths >= 6.0 => 25.0,
            $emergencyMonths <= 0.0 => 0.0,
            default => round(($emergencyMonths / 6.0) * 25.0, 1),
        };

        // Pillar 3: Rasio Utang terhadap Pemasukan / DTI (25 points)
        $unpaidDebtTotal = (int) Debt::where('user_id', $user->id)
            ->where('type', Debt::TYPE_DEBT)
            ->where('status', Debt::STATUS_UNPAID)
            ->sum('amount');

        $dtiPercent = $income > 0
            ? round(($unpaidDebtTotal / $income) * 100, 1)
            : ($unpaidDebtTotal > 0 ? 100.0 : 0.0);

        $debtScore = match (true) {
            $dtiPercent <= 0.0 => 25.0,
            $dtiPercent <= 30.0 => round(25.0 - (($dtiPercent / 30.0) * 7.0), 1),
            $dtiPercent <= 50.0 => round(18.0 - ((($dtiPercent - 30.0) / 20.0) * 8.0), 1),
            $dtiPercent < 100.0 => round(10.0 - ((($dtiPercent - 50.0) / 50.0) * 10.0), 1),
            default => 0.0,
        };

        // Pillar 4: Kepatuhan Anggaran (20 points)
        $budgets = Budget::where('user_id', $user->id)
            ->where('period_month', $month)
            ->where('period_year', $year)
            ->get();

        $totalBudgets = $budgets->count();
        $compliantBudgets = 0;

        if ($totalBudgets === 0) {
            $budgetCompliancePercent = 50.0;
            $budgetScore = 10.0;
            $budgetNote = 'Belum ada anggaran kategori di bulan ini (diberi nilai netral 10/20).';
        } else {
            foreach ($budgets as $b) {
                $spent = $this->budgetEvaluator->calculateSpent($user->id, (int) $b->category_id, $month, $year);
                if ($spent <= $b->limit_amount) {
                    $compliantBudgets++;
                }
            }
            $budgetCompliancePercent = round(($compliantBudgets / $totalBudgets) * 100, 1);
            $budgetScore = round(($compliantBudgets / $totalBudgets) * 20.0, 1);
            $budgetNote = "{$compliantBudgets} dari {$totalBudgets} kategori anggaran tetap di bawah batas 100%.";
        }

        $totalScore = (int) round(min(100, max(0, $savingsScore + $emergencyScore + $debtScore + $budgetScore)));

        $predicate = match (true) {
            $totalScore >= 80 => 'Sangat Sehat',
            $totalScore >= 65 => 'Sehat',
            $totalScore >= 45 => 'Cukup',
            default => 'Perlu Perhatian',
        };

        $boosting = [];
        $dragging = [];

        if ($savingsRate >= 20.0) {
            $boosting[] = "Tingkat tabungan {$savingsRate}% melampaui target ideal (>= 20%).";
        } elseif ($savingsRate > 0) {
            $dragging[] = "Tingkat tabungan masih {$savingsRate}% (target ideal minimal 20%).";
        } else {
            $dragging[] = "Pengeluaran bulan ini melebihi atau menyamai pemasukan (tingkat tabungan {$savingsRate}%).";
        }

        if ($emergencyMonths >= 6.0) {
            $boosting[] = "Dana darurat cukup untuk {$emergencyMonths} bulan pengeluaran (ideal >= 6 bulan).";
        } elseif ($emergencyMonths >= 3.0) {
            $boosting[] = "Dana darurat bertahan {$emergencyMonths} bulan; terus tambah menuju 6 bulan.";
        } else {
            $dragging[] = "Dana darurat baru bertahan {$emergencyMonths} bulan pengeluaran (disarankan minimal 3–6 bulan).";
        }

        if ($dtiPercent <= 15.0) {
            $boosting[] = "Beban utang terhadap pemasukan sangat terkendali ({$dtiPercent}%).";
        } elseif ($dtiPercent <= 30.0) {
            $boosting[] = "Rasio utang {$dtiPercent}% masih dalam batas aman (<= 30%).";
        } else {
            $dragging[] = "Rasio utang belum lunas mencapai {$dtiPercent}% dari pemasukan bulanan.";
        }

        if ($totalBudgets > 0 && $compliantBudgets === $totalBudgets) {
            $boosting[] = "Seluruh {$totalBudgets} anggaran kategori patuh di bawah batas 100%.";
        } elseif ($totalBudgets > 0 && $compliantBudgets < $totalBudgets) {
            $overCount = $totalBudgets - $compliantBudgets;
            $dragging[] = "Ada {$overCount} kategori anggaran yang melewati batas 100%.";
        }

        return [
            'period' => [
                'month' => $month,
                'year' => $year,
                'used_3m_fallback' => $usedFallback3m,
            ],
            'total_score' => $totalScore,
            'predicate' => $predicate,
            'ratios' => [
                'savings_rate_percent' => $savingsRate,
                'emergency_fund_months' => $emergencyMonths,
                'emergency_fund_total' => $emergencyFundTotal,
                'avg_monthly_expense' => $avgMonthlyExpense,
                'debt_to_income_percent' => $dtiPercent,
                'unpaid_debt_total' => $unpaidDebtTotal,
                'budget_compliance_percent' => $budgetCompliancePercent,
            ],
            'pillars' => [
                [
                    'key' => 'savings_rate',
                    'label' => 'Tingkat Tabungan',
                    'score' => $savingsScore,
                    'max_score' => 30,
                    'actual_display' => "{$savingsRate}%",
                    'target_display' => '>= 20%',
                ],
                [
                    'key' => 'emergency_fund',
                    'label' => 'Dana Darurat',
                    'score' => $emergencyScore,
                    'max_score' => 25,
                    'actual_display' => "{$emergencyMonths} bln",
                    'target_display' => '>= 6 bln',
                ],
                [
                    'key' => 'debt_to_income',
                    'label' => 'Rasio Utang (DTI)',
                    'score' => $debtScore,
                    'max_score' => 25,
                    'actual_display' => "{$dtiPercent}%",
                    'target_display' => '<= 30%',
                ],
                [
                    'key' => 'budget_compliance',
                    'label' => 'Kepatuhan Anggaran',
                    'score' => $budgetScore,
                    'max_score' => 20,
                    'actual_display' => "{$budgetCompliancePercent}%",
                    'target_display' => '100% patuh',
                    'note' => $budgetNote,
                ],
            ],
            'factors_boosting' => $boosting,
            'factors_dragging' => $dragging,
        ];
    }
}
