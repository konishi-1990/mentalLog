<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SummaryRequest;
use App\Services\AnalyticsService;
use Illuminate\Http\JsonResponse;

/**
 * 外部連携 API：API キーで特定したユーザの記録状況。
 */
class SummaryController extends Controller
{
    public function __construct(private readonly AnalyticsService $analytics)
    {
    }

    public function show(SummaryRequest $request): JsonResponse
    {
        return response()->json(
            $this->analytics->apiSummary($request->user(), $request->days()),
        );
    }
}
