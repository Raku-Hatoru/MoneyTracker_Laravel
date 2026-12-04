<?php

namespace App\Services\Analytics;

use App\Models\BillReminder;
use App\Models\Budget;
use App\Models\Debt;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BudgetEvaluatorService;
use App\Services\CalendarPatternService;
use App\Services\ReportService;
use Illuminate\Support\Carbon;

class InsightRuleEngine
{
    public function __construct(
        private readonly ReportService $reportService,
        private readonly CalendarPatternService $calendarService,
        private readonly CashflowProjectionService $projectionService,
        private readonly AnomalyDetectionService $anomalyService,
        private readonly SmallExpenseAnalysisService $smallExpenseService,
        private readonly SubscriptionDetectorService $subscriptionService,
        private readonly FinancialHealthService $healthService,
        private readonly BudgetEvaluatorService $budgetEvaluator,
    ) {}

    /**
     * Evaluate 12 rule-based Indonesian financial insights (#18).
     *
     * @param  array<string, mixed>|null  $precomputed
     * @return list<array<string, mixed>>
     */
    public function generate(User $user, int $month, int $year, ?array $precomputed = null): array
    {
        $report = $precomputed['report'] ?? $this->reportService->getMonthlyReport($user, $month, $year);
        $heatmap = $precomputed['heatmap'] ?? $this->calendarService->getHeatmapAndPatterns($user, $month, $year);
        $projection = $precomputed['projection'] ?? $this->projectionService->project($user, $month, $year);
        $anomalies = $precomputed['anomalies'] ?? $this->anomalyService->detect($user);
        $smallExpenses = $precomputed['small_expenses'] ?? $this->smallExpenseService->analyze($user);
        $subscriptions = $precomputed['subscriptions'] ?? $this->subscriptionService->detect($user);
        $health = $precomputed['health'] ?? $this->healthService->evaluate($user, $month, $year);

        $insights = [];
        $topCategories = collect($report['top_categories'] ?? []);

        // Rule 1: Biggest category expense increase vs last month + peak week
        $biggestSpike = $topCategories
            ->filter(fn ($c) => ($c['previous_amount'] ?? 0) > 0 && ($c['delta_percent'] ?? 0) > 10)
            ->sortByDesc('delta_percent')
            ->first();

        if ($biggestSpike) {
            $peakWeek = $this->findPeakWeekForCategory($user->id, $biggestSpike['category_id'], $month, $year);
            $insights[] = $this->makeInsight(
                code: 'category_spike',
                severity: 'warning',
                title: "Lonjakan Kategori {$biggestSpike['name']}",
                message: "Pengeluaran {$biggestSpike['name']} naik {$biggestSpike['delta_percent']}% dibanding bulan lalu ({$this->rp($biggestSpike['amount'])} vs {$this->rp($biggestSpike['previous_amount'])}), terutama di {$peakWeek}.",
                relatedMetric: "{$biggestSpike['delta_percent']}%",
            );
        }

        // Rule 2: Biggest category expense decrease vs last month
        $biggestDrop = $topCategories
            ->filter(fn ($c) => ($c['previous_amount'] ?? 0) > 0 && ($c['delta_percent'] ?? 0) <= -10)
            ->sortBy('delta_percent')
            ->first();

        if ($biggestDrop) {
            $absDrop = abs((float) $biggestDrop['delta_percent']);
            $insights[] = $this->makeInsight(
                code: 'category_saving',
                severity: 'positive',
                title: "Penghematan pada {$biggestDrop['name']}",
                message: "Pengeluaran {$biggestDrop['name']} berhasil turun {$absDrop}% dibanding bulan lalu, menghemat {$this->rp(abs((int) $biggestDrop['delta_amount']))}.",
                relatedMetric: "-{$absDrop}%",
            );
        }

        // Rule 3: Z-Score anomaly alert
        $anomalyList = $anomalies['anomalies'] ?? [];
        if (count($anomalyList) > 0) {
            $topAnomaly = $anomalyList[0];
            $insights[] = $this->makeInsight(
                code: 'zscore_anomaly',
                severity: 'critical',
                title: "Anomali Pengeluaran {$topAnomaly['category_name']}",
                message: "Transaksi {$this->rp($topAnomaly['amount'])} di kategori {$topAnomaly['category_name']} tercatat {$topAnomaly['percent_above_mean']}% di atas rata-rata ({$this->rp($topAnomaly['category_mean'])}, Z-Score {$topAnomaly['z_score']}).",
                relatedMetric: "Z={$topAnomaly['z_score']}",
            );
        }

        // Rule 4: Subscription candidate detected
        $subCandidates = $subscriptions['candidates'] ?? [];
        if (count($subCandidates) > 0) {
            $firstSub = $subCandidates[0];
            $annualEst = (int) $firstSub['estimated_amount'] * ($firstSub['interval'] === 'weekly' ? 52 : 12);
            $insights[] = $this->makeInsight(
                code: 'subscription_candidate',
                severity: 'info',
                title: "Langganan Terdeteksi: {$firstSub['title']}",
                message: "Pola berulang {$firstSub['interval']} sekitar {$this->rp($firstSub['estimated_amount'])} terdeteksi ({$firstSub['occurrences']}x), setara {$this->rp($annualEst)} per tahun. Anda dapat mengonfirmasinya menjadi jadwal otomatis.",
                relatedMetric: $this->rp($annualEst).'/thn',
            );
        }

        // Rule 5: Cashflow end-of-month projection warning/status
        $projStatus = $projection['status'] ?? 'surplus';
        $projBal = (int) ($projection['projected_end_of_month_balance'] ?? 0);
        if ($projStatus === 'deficit') {
            $insights[] = $this->makeInsight(
                code: 'cashflow_deficit',
                severity: 'critical',
                title: 'Peringatan Proyeksi Defisit Akhir Bulan',
                message: "Saldo akhir bulan diproyeksikan defisit {$this->rp($projBal)} dengan estimasi pengeluaran variabel {$this->rp((int) $projection['estimated_variable_expense'])}.",
                relatedMetric: $this->rp($projBal),
            );
        } elseif ($projStatus === 'tight') {
            $insights[] = $this->makeInsight(
                code: 'cashflow_tight',
                severity: 'warning',
                title: 'Proyeksi Arus Kas Akhir Bulan Menipis',
                message: "Saldo akhir bulan diperkirakan tersisa tipis {$this->rp($projBal)}. Pertahankan batas belanja harian Anda.",
                relatedMetric: $this->rp($projBal),
            );
        } elseif ($projBal > 0) {
            $insights[] = $this->makeInsight(
                code: 'cashflow_surplus',
                severity: 'positive',
                title: 'Proyeksi Akhir Bulan Surplus',
                message: "Arus kas akhir bulan diproyeksikan tetap surplus sebesar {$this->rp($projBal)} berdasarkan sisa jadwal dan rata-rata harian.",
                relatedMetric: $this->rp($projBal),
            );
        }

        // Rule 6: Small recurring expenses (Latte Factor Q1)
        $latteMonthly = (int) ($smallExpenses['monthly_grand_total'] ?? 0);
        $latteAnnual = (int) ($smallExpenses['annual_projected_grand_total'] ?? 0);
        if ($latteMonthly > 0) {
            $insights[] = $this->makeInsight(
                code: 'latte_factor',
                severity: 'warning',
                title: 'Dampak Pengeluaran Kecil Berulang (<= Q1)',
                message: "Transaksi kecil di bawah {$this->rp((int) $smallExpenses['q1_threshold'])} yang berulang mencapai {$this->rp($latteMonthly)} dalam 30 hari, atau diproyeksikan {$this->rp($latteAnnual)} per tahun.",
                relatedMetric: $this->rp($latteAnnual).'/thn',
            );
        }

        // Rule 7: Weekday / Weekend spending pattern
        $highestDay = $heatmap['highest_spend_day'] ?? null;
        $wkAvg = (int) ($heatmap['weekend_vs_weekday']['weekday_avg'] ?? 0);
        $weAvg = (int) ($heatmap['weekend_vs_weekday']['weekend_avg'] ?? 0);
        if ($highestDay) {
            $compareText = $weAvg > $wkAvg && $wkAvg > 0
                ? 'Rata-rata akhir pekan lebih tinggi daripada hari kerja.'
                : 'Pengeluaran tertinggi terkonsentrasi di hari tersebut.';
            $insights[] = $this->makeInsight(
                code: 'weekday_pattern',
                severity: 'info',
                title: "Pola Hari Paling Boros: {$highestDay['label']}",
                message: "Rata-rata pengeluaran harian tertinggi jatuh pada hari {$highestDay['label']} ({$this->rp((int) $highestDay['average_amount'])}/hari). {$compareText}",
                relatedMetric: $highestDay['label'],
            );
        }

        // Rule 8: Post-payday early-month surge (tgl 1-10)
        $earlyPct = (float) ($heatmap['month_phases']['early']['percentage'] ?? 0);
        if ($earlyPct >= 45.0 && ($heatmap['total_expense'] ?? 0) > 0) {
            $insights[] = $this->makeInsight(
                code: 'payday_surge',
                severity: 'warning',
                title: 'Lonjakan Belanja Awal Bulan (Tgl 1–10)',
                message: "{$earlyPct}% pengeluaran bulan ini ({$this->rp((int) $heatmap['month_phases']['early']['total_amount'])}) terjadi pada 10 hari pertama. Atur tempo belanja pasca-gajian agar akhir bulan tetap lega.",
                relatedMetric: "{$earlyPct}%",
            );
        }

        // Rule 9: Budget >= 90% or >= 100% alert
        $budgets = Budget::with('category')
            ->where('user_id', $user->id)
            ->where('period_month', $month)
            ->where('period_year', $year)
            ->get();

        foreach ($budgets as $b) {
            $spent = $this->budgetEvaluator->calculateSpent($user->id, (int) $b->category_id, $month, $year);
            $pct = $b->limit_amount > 0 ? round(($spent / $b->limit_amount) * 100, 1) : 0.0;
            if ($pct >= 90.0) {
                $catName = $b->category?->name ?? 'Kategori';
                $insights[] = $this->makeInsight(
                    code: 'budget_critical',
                    severity: $pct >= 100 ? 'critical' : 'warning',
                    title: "Anggaran {$catName} Mencapai {$pct}%",
                    message: "Pemakaian anggaran {$catName} sudah {$this->rp($spent)} dari batas {$this->rp((int) $b->limit_amount)} ({$pct}%).",
                    relatedMetric: "{$pct}%",
                );
                break;
            }
        }

        // Rule 10: Savings goal progress evaluation
        $topGoal = SavingsGoal::where('user_id', $user->id)->orderByDesc('current_amount')->first();
        if ($topGoal && $topGoal->target_amount > 0) {
            $pct = round(($topGoal->current_amount / $topGoal->target_amount) * 100, 1);
            $insights[] = $this->makeInsight(
                code: 'savings_goal_eval',
                severity: $pct >= 50.0 ? 'positive' : 'info',
                title: "Progres Tabungan: {$topGoal->name}",
                message: "Target {$topGoal->name} telah terkumpul {$pct}% ({$this->rp((int) $topGoal->current_amount)} dari {$this->rp((int) $topGoal->target_amount)}).",
                relatedMetric: "{$pct}%",
            );
        }

        // Rule 11: Upcoming bill or debt due within 7 days
        $todayStr = Carbon::today()->toDateString();
        $next7Str = Carbon::today()->addDays(7)->toDateString();
        $dueBill = BillReminder::where('user_id', $user->id)
            ->where('status', BillReminder::STATUS_PENDING)
            ->whereBetween('due_date', [$todayStr, $next7Str])
            ->orderBy('due_date')
            ->first();
        $dueDebt = Debt::where('user_id', $user->id)
            ->where('status', Debt::STATUS_UNPAID)
            ->whereBetween('due_date', [$todayStr, $next7Str])
            ->orderBy('due_date')
            ->first();

        if ($dueBill || $dueDebt) {
            $itemLabel = $dueBill
                ? "tagihan {$dueBill->title} ({$this->rp((int) $dueBill->amount)}) jatuh tempo {$dueBill->due_date->format('d M')}"
                : "utang/piutang {$dueDebt->party_name} ({$this->rp((int) $dueDebt->amount)}) jatuh tempo {$dueDebt->due_date->format('d M')}";
            $insights[] = $this->makeInsight(
                code: 'upcoming_due_7d',
                severity: 'warning',
                title: 'Kewajiban Jatuh Tempo <= 7 Hari',
                message: "Siapkan dana untuk {$itemLabel} agar terhindar dari keterlambatan.",
                relatedMetric: '<= 7 hari',
            );
        }

        // Rule 12: Health score weakest pillar recommendation
        $ratios = $health['ratios'] ?? [];
        $savRate = (float) ($ratios['savings_rate_percent'] ?? 0);
        $emMonths = (float) ($ratios['emergency_fund_months'] ?? 0);
        $dti = (float) ($ratios['debt_to_income_percent'] ?? 0);

        if ($savRate < 20.0) {
            $insights[] = $this->makeInsight(
                code: 'health_recommendation',
                severity: 'info',
                title: 'Rekomendasi Rasio Tabungan',
                message: "Tingkat tabungan Anda saat ini {$savRate}%. Naikkan porsi tabungan menuju 20% dari pemasukan untuk mendongkrak skor kesehatan keuangan ({$health['total_score']}/100).",
                relatedMetric: "{$savRate}% / 20%",
            );
        } elseif ($emMonths < 3.0) {
            $insights[] = $this->makeInsight(
                code: 'health_recommendation',
                severity: 'info',
                title: 'Rekomendasi Dana Darurat',
                message: "Dana darurat saat ini baru bertahan {$emMonths} bulan pengeluaran. Bangun cadangan minimal 3–6 bulan untuk skor {$health['total_score']}/100 yang lebih kokoh.",
                relatedMetric: "{$emMonths} bln",
            );
        } elseif ($dti > 30.0) {
            $insights[] = $this->makeInsight(
                code: 'health_recommendation',
                severity: 'warning',
                title: 'Rekomendasi Penurunan Rasio Utang',
                message: "Rasio utang terhadap pemasukan mencapai {$dti}%. Prioritaskan pelunasan utang di bawah 30% agar beban arus kas lebih ringan.",
                relatedMetric: "{$dti}%",
            );
        } else {
            $insights[] = $this->makeInsight(
                code: 'health_recommendation',
                severity: 'positive',
                title: "Kesehatan Keuangan {$health['predicate']}",
                message: "Skor kesehatan keuangan Anda {$health['total_score']}/100 dengan tingkat tabungan {$savRate}% dan dana darurat {$emMonths} bulan. Pertahankan konsistensi!",
                relatedMetric: "{$health['total_score']}/100",
            );
        }

        return $insights;
    }

    private function findPeakWeekForCategory(int $userId, ?int $categoryId, int $month, int $year): string
    {
        if (! $categoryId) {
            return 'bulan berjalan';
        }

        $start = Carbon::create($year, $month, 1)->startOfMonth()->toDateString();
        $end = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        $txs = Transaction::where('user_id', $userId)
            ->where('type', Transaction::TYPE_EXPENSE)
            ->where('category_id', $categoryId)
            ->whereBetween('transaction_date', [$start, $end])
            ->get(['amount', 'transaction_date']);

        if ($txs->isEmpty()) {
            return 'bulan berjalan';
        }

        $weeks = [1 => 0, 2 => 0, 3 => 0, 4 => 0];
        foreach ($txs as $tx) {
            $day = (int) Carbon::parse($tx->transaction_date)->day;
            $wk = min(4, (int) ceil($day / 7));
            $weeks[$wk] += (int) $tx->amount;
        }
        arsort($weeks);
        $topWeek = array_key_first($weeks);

        return match ($topWeek) {
            1 => 'minggu pertama',
            2 => 'minggu kedua',
            3 => 'minggu ketiga',
            default => 'minggu keempat',
        };
    }

    /**
     * @return array{code: string, severity: string, title: string, message: string, related_metric: string}
     */
    private function makeInsight(
        string $code,
        string $severity,
        string $title,
        string $message,
        string $relatedMetric,
    ): array {
        return [
            'code' => $code,
            'severity' => $severity,
            'title' => $title,
            'message' => $message,
            'related_metric' => $relatedMetric,
        ];
    }

    private function rp(int $amount): string
    {
        $prefix = $amount < 0 ? '-Rp ' : 'Rp ';

        return $prefix.number_format(abs($amount), 0, ',', '.');
    }
}
