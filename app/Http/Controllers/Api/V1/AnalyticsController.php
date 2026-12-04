<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Wallet;
use App\Services\Analytics\AnomalyDetectionService;
use App\Services\Analytics\CashflowProjectionService;
use App\Services\Analytics\FinancialHealthService;
use App\Services\Analytics\InsightRuleEngine;
use App\Services\Analytics\SmallExpenseAnalysisService;
use App\Services\Analytics\SubscriptionDetectorService;
use App\Services\CalendarPatternService;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AnalyticsController extends Controller
{
    public function __construct(
        private readonly CashflowProjectionService $projectionService,
        private readonly AnomalyDetectionService $anomalyService,
        private readonly SmallExpenseAnalysisService $smallExpenseService,
        private readonly SubscriptionDetectorService $subscriptionService,
        private readonly FinancialHealthService $healthService,
        private readonly InsightRuleEngine $insightEngine,
        private readonly ReportService $reportService,
        private readonly CalendarPatternService $calendarService,
    ) {}

    public function overview(Request $request): JsonResponse
    {
        $user = $request->user();
        [$month, $year] = $this->resolvePeriod($request);

        $projection = $this->projectionService->project($user, $month, $year);
        $anomalies = $this->anomalyService->detect($user);
        $smallExpenses = $this->smallExpenseService->analyze($user);
        $subscriptions = $this->subscriptionService->detect($user);
        $health = $this->healthService->evaluate($user, $month, $year);
        $report = $this->reportService->getMonthlyReport($user, $month, $year);
        $heatmap = $this->calendarService->getHeatmapAndPatterns($user, $month, $year);

        $insights = $this->insightEngine->generate($user, $month, $year, [
            'projection' => $projection,
            'anomalies' => $anomalies,
            'small_expenses' => $smallExpenses,
            'subscriptions' => $subscriptions,
            'health' => $health,
            'report' => $report,
            'heatmap' => $heatmap,
        ]);

        return response()->json([
            'data' => [
                'period' => ['month' => $month, 'year' => $year],
                'cashflow_projection' => $projection,
                'anomalies' => $anomalies,
                'small_expenses' => $smallExpenses,
                'subscriptions' => $subscriptions,
                'health_score' => $health,
                'insights' => $insights,
            ],
        ]);
    }

    public function cashflowProjection(Request $request): JsonResponse
    {
        [$month, $year] = $this->resolvePeriod($request);

        return response()->json([
            'data' => $this->projectionService->project($request->user(), $month, $year),
        ]);
    }

    public function anomalies(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->anomalyService->detect($request->user()),
        ]);
    }

    public function smallExpenses(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->smallExpenseService->analyze($request->user()),
        ]);
    }

    public function subscriptions(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->subscriptionService->detect($request->user()),
        ]);
    }

    public function confirmSubscription(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'signature' => ['nullable', 'string', 'max:191'],
            'title' => ['required', 'string', 'max:120'],
            'wallet_id' => ['required', 'integer'],
            'category_id' => ['required', 'integer'],
            'amount' => ['required', 'integer', 'min:1'],
            'frequency' => ['required', 'in:weekly,monthly'],
            'next_run_date' => ['required', 'date_format:Y-m-d'],
        ]);

        if (! Wallet::where('id', $validated['wallet_id'])->where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages(['wallet_id' => ['Dompet tidak valid.']]);
        }

        if (! Category::where('id', $validated['category_id'])->where('user_id', $user->id)->where('type', 'expense')->exists()) {
            throw ValidationException::withMessages(['category_id' => ['Kategori pengeluaran tidak valid.']]);
        }

        $recurring = $this->subscriptionService->confirmCandidate($user, $validated);

        return response()->json([
            'message' => 'Kandidat langganan berhasil dikonfirmasi menjadi Transaksi Berulang.',
            'data' => $recurring,
        ], 201);
    }

    public function dismissSubscription(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'signature' => ['required', 'string', 'max:191'],
        ]);

        $this->subscriptionService->dismissCandidate($request->user(), $validated['signature']);

        return response()->json([
            'message' => 'Saran langganan diabaikan.',
        ]);
    }

    public function healthScore(Request $request): JsonResponse
    {
        [$month, $year] = $this->resolvePeriod($request);

        return response()->json([
            'data' => $this->healthService->evaluate($request->user(), $month, $year),
        ]);
    }

    public function insights(Request $request): JsonResponse
    {
        [$month, $year] = $this->resolvePeriod($request);

        return response()->json([
            'data' => $this->insightEngine->generate($request->user(), $month, $year),
        ]);
    }

    /**
     * @return array{int, int}
     */
    private function resolvePeriod(Request $request): array
    {
        $month = min(max((int) $request->query('month', now()->month), 1), 12);
        $year = min(max((int) $request->query('year', now()->year), 2020), 2100);

        return [$month, $year];
    }
}
