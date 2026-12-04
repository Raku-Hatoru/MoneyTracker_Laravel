<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\CalendarPatternService;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reportService,
        private readonly CalendarPatternService $calendarService,
    ) {}

    public function monthly(Request $request): JsonResponse
    {
        $month = min(max((int) $request->query('month', now()->month), 1), 12);
        $year = min(max((int) $request->query('year', now()->year), 2020), 2100);

        return response()->json([
            'data' => $this->reportService->getMonthlyReport($request->user(), $month, $year),
        ]);
    }

    public function yearly(Request $request): JsonResponse
    {
        $year = min(max((int) $request->query('year', now()->year), 2020), 2100);

        return response()->json([
            'data' => $this->reportService->getYearlyReport($request->user(), $year),
        ]);
    }

    public function calendarHeatmap(Request $request): JsonResponse
    {
        $month = min(max((int) $request->query('month', now()->month), 1), 12);
        $year = min(max((int) $request->query('year', now()->year), 2020), 2100);

        return response()->json([
            'data' => $this->calendarService->getHeatmapAndPatterns($request->user(), $month, $year),
        ]);
    }
}
