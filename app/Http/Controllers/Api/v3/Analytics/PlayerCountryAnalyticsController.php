<?php

namespace App\Http\Controllers\Api\v3\Analytics;

use App\Domains\Analytics\Services\PlayerCountryDistribution;
use Illuminate\Http\JsonResponse;

class PlayerCountryAnalyticsController
{
    public function __invoke(PlayerCountryDistribution $distribution): JsonResponse
    {
        return response()->json($distribution->execute());
    }
}
