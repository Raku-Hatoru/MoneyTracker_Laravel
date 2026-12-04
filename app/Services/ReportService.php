<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReportService
{
    private const MONTH_LABELS = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    /**
     * @return array<string, mixed>
     */
    public function getMonthlyReport(User $user, int $month, int $year): array
    {
        $currentStart = Carbon::create($year, $month, 1)->startOfMonth();
        $currentEnd = $currentStart->copy()->endOfMonth();

        $prevStart = $currentStart->copy()->subMonthNoOverflow()->startOfMonth();
        $prevEnd = $prevStart->copy()->endOfMonth();

        $current = $this->periodSummary($user->id, $currentStart, $currentEnd);
        $previous = $this->periodSummary($user->id, $prevStart, $prevEnd);

        return [
            'period' => [
                'type' => 'monthly',
                'month' => $month,
                'year' => $year,
                'label' => self::MONTH_LABELS[$month]." {$year}",
                'previous_label' => self::MONTH_LABELS[$prevStart->month]." {$prevStart->year}",
            ],
            'summary' => $current,
            'previous_summary' => $previous,
            'comparison' => $this->buildComparison($current, $previous),
            'top_categories' => $this->topExpenseCategories($user->id, $currentStart, $currentEnd, $prevStart, $prevEnd),
            'top_transactions' => $this->topExpenseTransactions($user->id, $currentStart, $currentEnd),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getYearlyReport(User $user, int $year): array
    {
        $currentStart = Carbon::create($year, 1, 1)->startOfYear();
        $currentEnd = $currentStart->copy()->endOfYear();

        $prevStart = $currentStart->copy()->subYearNoOverflow()->startOfYear();
        $prevEnd = $prevStart->copy()->endOfYear();

        $current = $this->periodSummary($user->id, $currentStart, $currentEnd);
        $previous = $this->periodSummary($user->id, $prevStart, $prevEnd);

        $grouped = Transaction::where('user_id', $user->id)
            ->whereBetween('transaction_date', [$currentStart->toDateString(), $currentEnd->toDateString()])
            ->whereIn('type', [Transaction::TYPE_INCOME, Transaction::TYPE_EXPENSE])
            ->get(['type', 'amount', 'transaction_date'])
            ->groupBy(fn (Transaction $t) => (int) Carbon::parse($t->transaction_date)->month);

        $monthlyBreakdown = [];
        for ($m = 1; $m <= 12; $m++) {
            $bucket = $grouped->get($m, collect());
            $inc = (int) $bucket->where('type', Transaction::TYPE_INCOME)->sum('amount');
            $exp = (int) $bucket->where('type', Transaction::TYPE_EXPENSE)->sum('amount');
            $monthlyBreakdown[] = [
                'month' => $m,
                'label' => self::MONTH_LABELS[$m],
                'income' => $inc,
                'expense' => $exp,
                'net' => $inc - $exp,
            ];
        }

        $activeMonths = collect($monthlyBreakdown)->filter(fn ($r) => $r['income'] > 0 || $r['expense'] > 0);
        $mostWasteful = $activeMonths->where('expense', '>', 0)->sortByDesc('expense')->first();
        $mostThrifty = $activeMonths->sortByDesc('net')->first();

        return [
            'period' => [
                'type' => 'yearly',
                'year' => $year,
                'label' => (string) $year,
                'previous_label' => (string) ($year - 1),
            ],
            'summary' => $current,
            'previous_summary' => $previous,
            'comparison' => $this->buildComparison($current, $previous),
            'monthly_breakdown' => $monthlyBreakdown,
            'most_wasteful_month' => $mostWasteful,
            'most_thrifty_month' => $mostThrifty,
            'top_categories' => $this->topExpenseCategories($user->id, $currentStart, $currentEnd, $prevStart, $prevEnd),
            'top_transactions' => $this->topExpenseTransactions($user->id, $currentStart, $currentEnd),
        ];
    }

    /**
     * @return array{total_income: int, total_expense: int, net_cashflow: int, savings_rate_percent: float}
     */
    private function periodSummary(int $userId, Carbon $start, Carbon $end): array
    {
        $row = Transaction::where('user_id', $userId)
            ->whereBetween('transaction_date', [$start->toDateString(), $end->toDateString()])
            ->whereIn('type', [Transaction::TYPE_INCOME, Transaction::TYPE_EXPENSE])
            ->selectRaw("
                COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) AS total_income,
                COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS total_expense
            ")
            ->first();

        $income = (int) ($row?->total_income ?? 0);
        $expense = (int) ($row?->total_expense ?? 0);
        $net = $income - $expense;
        $savingsRate = $income > 0 ? round(($net / $income) * 100, 1) : 0.0;

        return [
            'total_income' => $income,
            'total_expense' => $expense,
            'net_cashflow' => $net,
            'savings_rate_percent' => $savingsRate,
        ];
    }

    /**
     * @param  array{total_income: int, total_expense: int, net_cashflow: int, savings_rate_percent: float}  $current
     * @param  array{total_income: int, total_expense: int, net_cashflow: int, savings_rate_percent: float}  $previous
     * @return array<string, mixed>
     */
    private function buildComparison(array $current, array $previous): array
    {
        return [
            'income' => $this->deltaMetric($current['total_income'], $previous['total_income']),
            'expense' => $this->deltaMetric($current['total_expense'], $previous['total_expense']),
            'net_cashflow' => $this->deltaMetric($current['net_cashflow'], $previous['net_cashflow']),
        ];
    }

    /**
     * Safe delta computation when previous period equals zero (no division by zero).
     *
     * @return array{current: int, previous: int, delta_amount: int, delta_percent: float|null}
     */
    private function deltaMetric(int $current, int $previous): array
    {
        $deltaAmount = $current - $previous;
        $deltaPercent = match (true) {
            $previous === 0 && $current === 0 => 0.0,
            $previous === 0 => null,
            default => round(($deltaAmount / abs($previous)) * 100, 1),
        };

        return [
            'current' => $current,
            'previous' => $previous,
            'delta_amount' => $deltaAmount,
            'delta_percent' => $deltaPercent,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function topExpenseCategories(
        int $userId,
        Carbon $start,
        Carbon $end,
        Carbon $prevStart,
        Carbon $prevEnd,
    ): array {
        $currentRows = Transaction::query()
            ->where('transactions.user_id', $userId)
            ->where('transactions.type', Transaction::TYPE_EXPENSE)
            ->whereBetween('transactions.transaction_date', [$start->toDateString(), $end->toDateString()])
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
            ->limit(5)
            ->get();

        $prevByCat = Transaction::where('user_id', $userId)
            ->where('type', Transaction::TYPE_EXPENSE)
            ->whereBetween('transaction_date', [$prevStart->toDateString(), $prevEnd->toDateString()])
            ->groupBy('category_id')
            ->select('category_id', DB::raw('SUM(amount) as total_amount'))
            ->pluck('total_amount', 'category_id');

        return $currentRows->map(function ($row) use ($prevByCat): array {
            $curr = (int) $row->total_amount;
            $prev = (int) ($prevByCat->get($row->category_id) ?? 0);
            $delta = $this->deltaMetric($curr, $prev);

            return [
                'category_id' => $row->category_id !== null ? (int) $row->category_id : null,
                'name' => $row->name,
                'color_hex' => $row->color_hex,
                'icon' => $row->icon,
                'amount' => $curr,
                'previous_amount' => $prev,
                'delta_amount' => $delta['delta_amount'],
                'delta_percent' => $delta['delta_percent'],
            ];
        })->values()->all();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, Transaction>
     */
    private function topExpenseTransactions(int $userId, Carbon $start, Carbon $end)
    {
        return Transaction::with(['wallet', 'category', 'subcategory'])
            ->where('user_id', $userId)
            ->where('type', Transaction::TYPE_EXPENSE)
            ->whereBetween('transaction_date', [$start->toDateString(), $end->toDateString()])
            ->orderByDesc('amount')
            ->limit(5)
            ->get();
    }
}
