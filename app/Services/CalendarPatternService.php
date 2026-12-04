<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;

class CalendarPatternService
{
    private const WEEKDAY_LABELS = [
        1 => 'Sen',
        2 => 'Sel',
        3 => 'Rab',
        4 => 'Kam',
        5 => 'Jum',
        6 => 'Sab',
        7 => 'Min',
    ];

    /**
     * @return array<string, mixed>
     */
    public function getHeatmapAndPatterns(User $user, int $month, int $year): array
    {
        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $daysInMonth = $start->daysInMonth;

        // Strictly expense transactions (transfers & income excluded)
        $expenses = Transaction::where('user_id', $user->id)
            ->where('type', Transaction::TYPE_EXPENSE)
            ->whereBetween('transaction_date', [$start->toDateString(), $end->toDateString()])
            ->get(['id', 'amount', 'transaction_date']);

        $byDate = $expenses->groupBy(fn (Transaction $t) => Carbon::parse($t->transaction_date)->toDateString());
        $dailyAmounts = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $dateStr = $start->copy()->day($d)->toDateString();
            $dailyAmounts[$dateStr] = (int) $byDate->get($dateStr, collect())->sum('amount');
        }

        $maxDaily = max($dailyAmounts ?: [0]);

        $days = [];
        $weekdayBuckets = array_fill(1, 7, ['total' => 0, 'days_in_month' => 0]);
        $earlyTotal = 0;
        $midTotal = 0;
        $lateTotal = 0;

        for ($d = 1; $d <= $daysInMonth; $d++) {
            $date = $start->copy()->day($d);
            $dateStr = $date->toDateString();
            $amount = $dailyAmounts[$dateStr];
            $count = $byDate->get($dateStr, collect())->count();
            $isoDay = (int) $date->dayOfWeekIso; // 1=Mon..7=Sun

            $intensity = 0;
            if ($amount > 0 && $maxDaily > 0) {
                $ratio = $amount / $maxDaily;
                $intensity = match (true) {
                    $ratio <= 0.25 => 1,
                    $ratio <= 0.50 => 2,
                    $ratio <= 0.75 => 3,
                    default => 4,
                };
            }

            $days[] = [
                'date' => $dateStr,
                'day' => $d,
                'weekday' => $isoDay,
                'amount' => $amount,
                'count' => $count,
                'intensity' => $intensity,
            ];

            $weekdayBuckets[$isoDay]['total'] += $amount;
            $weekdayBuckets[$isoDay]['days_in_month']++;

            if ($d <= 10) {
                $earlyTotal += $amount;
            } elseif ($d <= 20) {
                $midTotal += $amount;
            } else {
                $lateTotal += $amount;
            }
        }

        $weekdayPatterns = [];
        foreach ($weekdayBuckets as $isoDay => $stats) {
            $daysCount = max(1, $stats['days_in_month']);
            $weekdayPatterns[] = [
                'day_of_week' => $isoDay,
                'label' => self::WEEKDAY_LABELS[$isoDay],
                'total_amount' => $stats['total'],
                'average_amount' => (int) round($stats['total'] / $daysCount),
                'days_count' => $stats['days_in_month'],
            ];
        }

        $highestWeekday = collect($weekdayPatterns)->where('total_amount', '>', 0)->sortByDesc('average_amount')->first();

        $workdayItems = collect($weekdayPatterns)->whereIn('day_of_week', [1, 2, 3, 4, 5]);
        $weekendItems = collect($weekdayPatterns)->whereIn('day_of_week', [6, 7]);

        $workdayDays = max(1, (int) $workdayItems->sum('days_count'));
        $weekendDays = max(1, (int) $weekendItems->sum('days_count'));
        $workdayTotal = (int) $workdayItems->sum('total_amount');
        $weekendTotal = (int) $weekendItems->sum('total_amount');

        $monthTotal = $earlyTotal + $midTotal + $lateTotal;
        $phasePct = fn (int $val): float => $monthTotal > 0 ? round(($val / $monthTotal) * 100, 1) : 0.0;

        return [
            'period' => [
                'month' => $month,
                'year' => $year,
                'first_weekday' => (int) $start->dayOfWeekIso,
                'days_in_month' => $daysInMonth,
            ],
            'max_daily_expense' => $maxDaily,
            'total_expense' => $monthTotal,
            'days' => $days,
            'weekday_patterns' => $weekdayPatterns,
            'highest_spend_day' => $highestWeekday,
            'weekend_vs_weekday' => [
                'weekday_total' => $workdayTotal,
                'weekday_avg' => (int) round($workdayTotal / $workdayDays),
                'weekend_total' => $weekendTotal,
                'weekend_avg' => (int) round($weekendTotal / $weekendDays),
            ],
            'month_phases' => [
                'early' => ['label' => 'Awal (1-10)', 'total_amount' => $earlyTotal, 'percentage' => $phasePct($earlyTotal)],
                'mid' => ['label' => 'Tengah (11-20)', 'total_amount' => $midTotal, 'percentage' => $phasePct($midTotal)],
                'late' => ['label' => 'Akhir (21-31)', 'total_amount' => $lateTotal, 'percentage' => $phasePct($lateTotal)],
            ],
        ];
    }
}
