<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Budget;
use App\Models\Category;
use App\Services\BudgetEvaluatorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BudgetController extends Controller
{
    public function __construct(
        private readonly BudgetEvaluatorService $evaluator,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $month = (int) $request->query('month', now()->month);
        $year = (int) $request->query('year', now()->year);

        $budgets = $user->budgets()
            ->with('category')
            ->where('period_month', $month)
            ->where('period_year', $year)
            ->orderBy('id')
            ->get();

        $data = $budgets->map(function (Budget $budget) use ($user, $month, $year): array {
            $spent = $this->evaluator->calculateSpent(
                $user->id,
                (int) $budget->category_id,
                $month,
                $year,
            );

            return $this->evaluator->serializeBudget($budget, $spent);
        })->values();

        return response()->json([
            'data' => $data,
            'meta' => [
                'month' => $month,
                'year' => $year,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'category_id' => ['required', 'integer'],
            'period_month' => ['required', 'integer', 'min:1', 'max:12'],
            'period_year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'limit_amount' => ['required', 'integer', 'min:1'],
        ]);

        $category = Category::where('id', $validated['category_id'])
            ->where('user_id', $user->id)
            ->where('type', Category::TYPE_EXPENSE)
            ->first();

        if (! $category) {
            throw ValidationException::withMessages([
                'category_id' => ['Anggaran hanya dapat dibuat untuk kategori pengeluaran milik Anda.'],
            ]);
        }

        $budget = Budget::updateOrCreate(
            [
                'user_id' => $user->id,
                'category_id' => $category->id,
                'period_month' => (int) $validated['period_month'],
                'period_year' => (int) $validated['period_year'],
            ],
            [
                'limit_amount' => (int) $validated['limit_amount'],
                'alerted_75' => false,
                'alerted_90' => false,
                'alerted_100' => false,
            ],
        );

        $budget->load('category');
        $periodDate = sprintf('%04d-%02d-01', $budget->period_year, $budget->period_month);
        $this->evaluator->evaluateForExpense($user, $category->id, $periodDate);
        $budget->refresh();

        $spent = $this->evaluator->calculateSpent(
            $user->id,
            $category->id,
            $budget->period_month,
            $budget->period_year,
        );

        return response()->json([
            'message' => 'Anggaran kategori berhasil disimpan.',
            'data' => $this->evaluator->serializeBudget($budget, $spent),
        ], 201);
    }

    public function update(Request $request, Budget $budget): JsonResponse
    {
        abort_if($budget->user_id !== $request->user()->id, 403);

        $validated = $request->validate([
            'limit_amount' => ['required', 'integer', 'min:1'],
        ]);

        $budget->update([
            'limit_amount' => (int) $validated['limit_amount'],
            'alerted_75' => false,
            'alerted_90' => false,
            'alerted_100' => false,
        ]);

        $user = $request->user();
        $periodDate = sprintf('%04d-%02d-01', $budget->period_year, $budget->period_month);
        $this->evaluator->evaluateForExpense($user, (int) $budget->category_id, $periodDate);

        $budget->refresh()->load('category');
        $spent = $this->evaluator->calculateSpent(
            $user->id,
            (int) $budget->category_id,
            $budget->period_month,
            $budget->period_year,
        );

        return response()->json([
            'message' => 'Anggaran kategori berhasil diperbarui.',
            'data' => $this->evaluator->serializeBudget($budget, $spent),
        ]);
    }

    public function destroy(Request $request, Budget $budget): JsonResponse
    {
        abort_if($budget->user_id !== $request->user()->id, 403);

        $budget->delete();

        return response()->json([
            'message' => 'Anggaran kategori berhasil dihapus.',
        ]);
    }
}
