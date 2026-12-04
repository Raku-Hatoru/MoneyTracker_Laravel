<?php

namespace App\Services;

use App\Models\BillReminder;
use App\Models\Budget;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public function __construct(
        private readonly BudgetEvaluatorService $budgetEvaluator,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function getDashboard(User $user, int $month, int $year): array
    {
        $wallets = $user->wallets()->get();
        $totalBalance = (int) $wallets->sum('current_balance');

        $targetStart = Carbon::create($year, $month, 1)->startOfMonth();
        $targetEnd = $targetStart->copy()->endOfMonth();

        // Exclude transfers strictly from income & expense
        $totals = Transaction::where('user_id', $user->id)
            ->whereBetween('transaction_date', [$targetStart->toDateString(), $targetEnd->toDateString()])
            ->whereIn('type', [Transaction::TYPE_INCOME, Transaction::TYPE_EXPENSE])
            ->selectRaw("
                COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) AS total_income,
                COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS total_expense
            ")
            ->first();

        $totalIncome = (int) ($totals?->total_income ?? 0);
        $totalExpense = (int) ($totals?->total_expense ?? 0);

        // 6-month trend ending at selected month/year
        $trendStart = $targetStart->copy()->subMonthsNoOverflow(5)->startOfMonth();
        $trendRows = Transaction::where('user_id', $user->id)
            ->whereBetween('transaction_date', [$trendStart->toDateString(), $targetEnd->toDateString()])
            ->whereIn('type', [Transaction::TYPE_INCOME, Transaction::TYPE_EXPENSE])
            ->get(['type', 'amount', 'transaction_date'])
            ->groupBy(fn (Transaction $t) => Carbon::parse($t->transaction_date)->format('Y-m'));

        $monthlyTrend = [];
        for ($i = 5; $i >= 0; $i--) {
            $cursor = $targetStart->copy()->subMonthsNoOverflow($i);
            $key = $cursor->format('Y-m');
            $bucket = $trendRows->get($key, collect());
            $monthlyTrend[] = [
                'month' => (int) $cursor->month,
                'year' => (int) $cursor->year,
                'label' => $cursor->format('M'),
                'income' => (int) $bucket->where('type', Transaction::TYPE_INCOME)->sum('amount'),
                'expense' => (int) $bucket->where('type', Transaction::TYPE_EXPENSE)->sum('amount'),
            ];
        }

        // Expense breakdown by category
        $categoryRows = Transaction::query()
            ->where('transactions.user_id', $user->id)
            ->where('transactions.type', Transaction::TYPE_EXPENSE)
            ->whereBetween('transactions.transaction_date', [$targetStart->toDateString(), $targetEnd->toDateString()])
            ->leftJoin('categories', 'transactions.category_id', '=', 'categories.id')
            ->groupBy('transactions.category_id', 'categories.name', 'categories.color_hex', 'categories.icon')
            ->select([
                'transactions.category_id',
                DB::raw("COALESCE(categories.name, 'Lainnya') as name"),
                DB::raw("COALESCE(categories.color_hex, '#1C1B1B') as color_hex"),
                DB::raw("COALESCE(categories.icon, 'category') as icon"),
                DB::raw('SUM(transactions.amount) as total_amount'),
            ])
            ->orderByDesc('total_amount')
            ->get();

        $categoryBreakdown = $categoryRows->map(function ($row) use ($totalExpense): array {
            $amount = (int) $row->total_amount;
            $percent = $totalExpense > 0 ? round(($amount / $totalExpense) * 100, 1) : 0.0;

            return [
                'category_id' => $row->category_id !== null ? (int) $row->category_id : null,
                'name' => $row->name,
                'color_hex' => $row->color_hex,
                'icon' => $row->icon,
                'amount' => $amount,
                'percentage' => $percent,
            ];
        })->values()->all();

        // Top 3 most critical budgets in selected month
        $criticalBudgets = $user->budgets()
            ->with('category')
            ->where('period_month', $month)
            ->where('period_year', $year)
            ->get()
            ->map(function (Budget $b) use ($user, $month, $year): array {
                $spent = $this->budgetEvaluator->calculateSpent($user->id, (int) $b->category_id, $month, $year);

                return $this->budgetEvaluator->serializeBudget($b, $spent);
            })
            ->sortByDesc('percentage')
            ->take(3)
            ->values()
            ->all();

        // Nearest upcoming pending bills
        $upcomingBills = $user->billReminders()
            ->where('status', BillReminder::STATUS_PENDING)
            ->orderBy('due_date')
            ->take(3)
            ->get();

        // Latest 5 transactions
        $recentTransactions = $user->transactions()
            ->with(['wallet', 'destinationWallet', 'category', 'subcategory', 'tags'])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->take(5)
            ->get();

        return [
            'period' => [
                'month' => $month,
                'year' => $year,
            ],
            'total_balance' => $totalBalance,
            'wallets' => $wallets,
            'summary' => [
                'total_income' => $totalIncome,
                'total_expense' => $totalExpense,
                'net_cashflow' => $totalIncome - $totalExpense,
            ],
            'monthly_trend' => $monthlyTrend,
            'category_breakdown' => $categoryBreakdown,
            'critical_budgets' => $criticalBudgets,
            'upcoming_bills' => $upcomingBills,
            'recent_transactions' => $recentTransactions,
        ];
    }
}
