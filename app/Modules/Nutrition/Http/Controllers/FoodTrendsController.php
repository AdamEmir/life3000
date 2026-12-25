<?php

namespace App\Modules\Nutrition\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Nutrition\Enums\FoodTrendRange;
use App\Modules\Nutrition\Services\FoodTrends;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The food trends page: calories, protein and nutrient averages over 7, 30 or 90 days.
 */
class FoodTrendsController extends Controller
{
    /**
     * Show the trends for ?range=7d|30d|90d (anything else shows 30d).
     *
     * Props: trends (FoodTrendsData: range, from, to, days, loggedDays, targets, limits, averages).
     */
    public function index(Request $request, FoodTrends $trends): Response
    {
        $range = FoodTrendRange::tryFrom(is_string($asked = $request->query('range')) ? $asked : '') ?? FoodTrendRange::ThirtyDays;

        return Inertia::render('nutrition/Trends', [
            'trends' => $trends->for($request->user(), $range),
        ]);
    }
}
