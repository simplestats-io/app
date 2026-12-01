<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StatsHitRequest;
use App\Services\StatsHitService;
use Illuminate\Http\JsonResponse;

class StatsHitController extends Controller
{
    public function store(StatsHitRequest $request, StatsHitService $hits): JsonResponse
    {
        $tracked = $hits->track($request->validated());

        return response()->json([
            'message' => $tracked ? 'Stats Hit Request accepted.' : 'Not counted as a page view.',
            'tracked' => $tracked,
        ]);
    }
}
