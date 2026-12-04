<?php

namespace App\Services\Analytics;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;

class AnomalyDetectionService
{
    public const MIN_TRANSACTIONS_PER_CATEGORY = 10;
    public const Z_SCORE_THRESHOLD = 2.0;

    /**
     * Detect category expense anomalies where amount > mean + 2*SD (#12).
     * Requires at least 10 expense transactions in the category.
     *
     * @return array<string, mixed>
     */
    public function detect(User $user): array
    {
        $expenses = Transaction::with('category')
            ->where('user_id', $user->id)
            ->where('type', Transaction::TYPE_EXPENSE)
            ->whereNotNull('category_id')
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->get();

        $byCategory = $expenses->groupBy('category_id');
        $eligibleCategoriesCount = 0;
        $anomalies = [];

        foreach ($byCategory as $categoryId => $items) {
            $count = $items->count();
            if ($count < self::MIN_TRANSACTIONS_PER_CATEGORY) {
                continue;
            }

            $eligibleCategoriesCount++;
            $amounts = $items->pluck('amount')->map(fn ($v) => (float) $v)->values()->all();
            $mean = array_sum($amounts) / $count;

            $varianceSum = 0.0;
            foreach ($amounts as $val) {
                $varianceSum += ($val - $mean) ** 2;
            }
            // Sample standard deviation (N >= 10)
            $sd = sqrt($varianceSum / max(1, $count - 1));

            if ($sd <= 0.0) {
                continue;
            }

            $cutoff = $mean + (self::Z_SCORE_THRESHOLD * $sd);

            foreach ($items as $tx) {
                if ((float) $tx->amount <= $cutoff) {
                    continue;
                }

                $zScore = ((float) $tx->amount - $mean) / $sd;
                $percentAboveMean = $mean > 0 ? round((((float) $tx->amount - $mean) / $mean) * 100, 1) : 0.0;

                $anomalies[] = [
                    'transaction_id' => $tx->id,
                    'transaction_date' => Carbon::parse($tx->transaction_date)->toDateString(),
                    'note' => $tx->note,
                    'category_id' => (int) $categoryId,
                    'category_name' => $tx->category?->name ?? 'Kategori',
                    'category_color_hex' => $tx->category?->color_hex ?? '#B7102A',
                    'amount' => (int) $tx->amount,
                    'category_mean' => (int) round($mean),
                    'category_sd' => (int) round($sd),
                    'z_score' => round($zScore, 2),
                    'percent_above_mean' => $percentAboveMean,
                ];
            }
        }

        usort($anomalies, fn (array $a, array $b) => $b['z_score'] <=> $a['z_score']);

        $message = null;
        if ($eligibleCategoriesCount === 0) {
            $message = 'Belum ada kategori pengeluaran dengan minimal 10 transaksi untuk menghitung Z-Score.';
        } elseif (count($anomalies) === 0) {
            $message = 'Tidak ada lonjakan pengeluaran tidak wajar (> mean + 2 SD) pada kategori yang memenuhi syarat.';
        }

        return [
            'min_transactions_required' => self::MIN_TRANSACTIONS_PER_CATEGORY,
            'eligible_categories_count' => $eligibleCategoriesCount,
            'anomalies' => $anomalies,
            'message' => $message,
        ];
    }
}
