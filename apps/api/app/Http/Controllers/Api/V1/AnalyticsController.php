<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAnalyticsEventsRequest;
use App\Services\Analytics\AnalyticsIngestService;
use Illuminate\Http\JsonResponse;

class AnalyticsController extends Controller
{
    public function store(
        StoreAnalyticsEventsRequest $request,
        AnalyticsIngestService $ingestService,
    ): JsonResponse {
        $ingestService->ingest($request->validated(), $request);

        return response()->json(status: 202);
    }
}
