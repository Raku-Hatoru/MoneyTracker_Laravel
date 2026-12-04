<?php

namespace App\Services\Analytics;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;

class SmallExpenseAnalysisService
{
    /**
     * Analyze recurring small expenses <= Q1 (25th percentile) over last 30 days (#13).
     *
     * @return array<string, mixed>
     */
    public function analyze(User $user): array
    {
        $today = Carbon::today();
        $window90 = $today->copy()->subDays(89)->toDateString();
        $window30 = $today->copy()->subDays(29)->toDateString();

        $baseline90 = Transaction::where('user_id', $user->id)
            ->where('type', Transaction::TYPE_EXPENSE)
            ->whereBetween('transaction_date', [$window90, $today->toDateString()])
            ->orderBy('amount')
            ->pluck('amount')
            ->map(fn ($v) => (int) $v)
            ->values()
            ->all();

        if (count($baseline90) < 4) {
            $baseline90 = Transaction::where('user_id', $user->id)
                ->where('type', Transaction::TYPE_EXPENSE)
                ->orderBy('amount')
                ->pluck('amount')
                ->map(fn ($v) => (int) $v)
                ->values()
                ->all();
        }

        if (count($baseline90) < 4) {
            return [
                'insufficient_data' => true,
                'q1_threshold' => 0,
                'items' => [],
                'monthly_grand_total' => 0,
                'annual_projected_grand_total' => 0,
                'message' => 'Catat minimal 4 transaksi pengeluaran untuk menghitung kuartil bawah (Q1) Latte Factor.',
            ];
        }

        $q1Threshold = $this->calculateQ1($baseline90);

        $recentSmall = Transaction::with(['category', 'subcategory'])
            ->where('user_id', $user->id)
            ->where('type', Transaction::TYPE_EXPENSE)
            ->whereBetween('transaction_date', [$window30, $today->toDateString()])
            ->where('amount', '<=', $q1Threshold)
            ->get();

        $groups = [];
        foreach ($recentSmall as $tx) {
            $stem = $this->normalizeNoteStem($tx->note);
            $key = implode('|', [
                $tx->category_id ?? 0,
                $tx->subcategory_id ?? 0,
                $stem !== '' ? $stem : ($tx->category?->name ?? 'kecil'),
            ]);

            if (! isset($groups[$key])) {
                $displayLabel = $stem !== ''
                    ? ucfirst($stem)
                    : ($tx->subcategory?->name ?? $tx->category?->name ?? 'Pengeluaran Kecil');

                $groups[$key] = [
                    'label' => $displayLabel,
                    'category_name' => $tx->category?->name ?? 'Lainnya',
                    'category_color_hex' => $tx->category?->color_hex ?? '#FDAB12',
                    'amounts' => [],
                ];
            }

            $groups[$key]['amounts'][] = (int) $tx->amount;
        }

        $items = [];
        $monthlyGrandTotal = 0;

        foreach ($groups as $group) {
            $freq = count($group['amounts']);
            if ($freq < 3) {
                continue;
            }

            $monthlyTotal = array_sum($group['amounts']);
            $avgAmount = (int) round($monthlyTotal / $freq);
            $annualTotal = $monthlyTotal * 12;

            $monthlyGrandTotal += $monthlyTotal;

            $items[] = [
                'label' => $group['label'],
                'category_name' => $group['category_name'],
                'category_color_hex' => $group['category_color_hex'],
                'frequency' => $freq,
                'average_amount' => $avgAmount,
                'monthly_total' => $monthlyTotal,
                'projected_annual_total' => $annualTotal,
            ];
        }

        usort($items, fn (array $a, array $b) => $b['monthly_total'] <=> $a['monthly_total']);

        return [
            'insufficient_data' => false,
            'q1_threshold' => $q1Threshold,
            'items' => $items,
            'monthly_grand_total' => $monthlyGrandTotal,
            'annual_projected_grand_total' => $monthlyGrandTotal * 12,
            'message' => count($items) === 0
                ? 'Belum ada pengeluaran kecil (<= Q1) yang berulang minimal 3 kali dalam 30 hari terakhir.'
                : null,
        ];
    }

    /**
     * Compute 25th percentile using linear interpolation on a sorted ascending list.
     *
     * @param  list<int>  $sorted
     */
    private function calculateQ1(array $sorted): int
    {
        $n = count($sorted);
        $pos = 0.25 * ($n - 1);
        $lower = (int) floor($pos);
        $upper = (int) ceil($pos);

        if ($lower === $upper) {
            return $sorted[$lower];
        }

        $weight = $pos - $lower;

        return (int) round($sorted[$lower] + ($weight * ($sorted[$upper] - $sorted[$lower])));
    }

    private function normalizeNoteStem(?string $note): string
    {
        if (! $note) {
            return '';
        }
        $clean = mb_strtolower(trim($note));
        $clean = (string) preg_replace('/\s*#?\d+$/', '', $clean);
        $clean = (string) preg_replace('/\s+/', ' ', $clean);

        return trim($clean);
    }
}
