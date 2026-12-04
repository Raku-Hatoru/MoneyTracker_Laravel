<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SavingsGoal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SavingsGoalController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $goals = $request->user()
            ->savingsGoals()
            ->with('deposits')
            ->orderByDesc('id')
            ->get()
            ->map(fn (SavingsGoal $goal) => $this->serializeGoal($goal));

        return response()->json([
            'data' => $goals,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'target_amount' => ['required', 'integer', 'min:1'],
            'target_date' => ['nullable', 'date_format:Y-m-d'],
            'color_hex' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'icon' => ['nullable', 'string', 'max:64'],
        ]);

        $goal = $request->user()->savingsGoals()->create([
            'name' => $validated['name'],
            'target_amount' => (int) $validated['target_amount'],
            'current_amount' => 0,
            'target_date' => $validated['target_date'] ?? null,
            'color_hex' => strtoupper((string) ($validated['color_hex'] ?? '#465B8B')),
            'icon' => $validated['icon'] ?? 'savings',
        ]);

        return response()->json([
            'message' => 'Target tabungan berhasil dibuat.',
            'data' => $this->serializeGoal($goal->load('deposits')),
        ], 201);
    }

    public function update(Request $request, SavingsGoal $savingsGoal): JsonResponse
    {
        abort_if($savingsGoal->user_id !== $request->user()->id, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'target_amount' => ['required', 'integer', 'min:1'],
            'target_date' => ['nullable', 'date_format:Y-m-d'],
            'color_hex' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'icon' => ['nullable', 'string', 'max:64'],
        ]);

        $savingsGoal->update([
            'name' => $validated['name'],
            'target_amount' => (int) $validated['target_amount'],
            'target_date' => $validated['target_date'] ?? null,
            'color_hex' => strtoupper((string) ($validated['color_hex'] ?? $savingsGoal->color_hex)),
            'icon' => $validated['icon'] ?? $savingsGoal->icon,
        ]);

        return response()->json([
            'message' => 'Target tabungan berhasil diperbarui.',
            'data' => $this->serializeGoal($savingsGoal->fresh('deposits')),
        ]);
    }

    public function destroy(Request $request, SavingsGoal $savingsGoal): JsonResponse
    {
        abort_if($savingsGoal->user_id !== $request->user()->id, 403);

        $savingsGoal->delete();

        return response()->json([
            'message' => 'Target tabungan berhasil dihapus.',
        ]);
    }

    /**
     * Add manual deposit to savings goal (standalone tracker — never mutates Bank/Tunai wallets).
     */
    public function storeDeposit(Request $request, SavingsGoal $savingsGoal): JsonResponse
    {
        abort_if($savingsGoal->user_id !== $request->user()->id, 403);

        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'deposit_date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $goal = DB::transaction(function () use ($savingsGoal, $validated): SavingsGoal {
            $locked = SavingsGoal::whereKey($savingsGoal->id)->lockForUpdate()->firstOrFail();

            $locked->deposits()->create([
                'amount' => (int) $validated['amount'],
                'deposit_date' => $validated['deposit_date'],
                'note' => $validated['note'] ?? null,
            ]);

            $locked->current_amount = (int) $locked->current_amount + (int) $validated['amount'];
            $locked->save();

            return $locked->load('deposits');
        });

        return response()->json([
            'message' => 'Setoran tabungan berhasil dicatat (saldo dompet tidak berubah).',
            'data' => $this->serializeGoal($goal),
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeGoal(SavingsGoal $goal): array
    {
        $target = (int) $goal->target_amount;
        $current = (int) $goal->current_amount;
        $progressPercent = $target > 0 ? min(round(($current / $target) * 100, 1), 100.0) : 0.0;

        $estimatedCompletionDate = null;
        if ($current >= $target) {
            $estimatedCompletionDate = now()->toDateString();
        } elseif ($goal->deposits->isNotEmpty() && $current > 0) {
            $avgPerDeposit = $goal->deposits->avg('amount');
            $remaining = max(0, $target - $current);
            if ($avgPerDeposit > 0) {
                $firstDate = Carbon::parse($goal->deposits->last()->deposit_date);
                $lastDate = Carbon::parse($goal->deposits->first()->deposit_date);
                $spanDays = max(1, $firstDate->diffInDays($lastDate));
                $avgDailyRate = $goal->deposits->count() > 1
                    ? $current / $spanDays
                    : $avgPerDeposit / 30;
                if ($avgDailyRate > 0) {
                    $daysNeeded = (int) ceil($remaining / $avgDailyRate);
                    $estimatedCompletionDate = now()->addDays(min($daysNeeded, 3650))->toDateString();
                }
            }
        }

        return [
            'id' => $goal->id,
            'user_id' => $goal->user_id,
            'name' => $goal->name,
            'target_amount' => $target,
            'current_amount' => $current,
            'target_date' => $goal->target_date?->format('Y-m-d'),
            'color_hex' => $goal->color_hex,
            'icon' => $goal->icon,
            'progress_percent' => $progressPercent,
            'estimated_completion_date' => $estimatedCompletionDate,
            'deposits' => $goal->deposits,
        ];
    }
}
