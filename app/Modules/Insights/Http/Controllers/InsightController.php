<?php

namespace App\Modules\Insights\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Insights\Services\WeeklyInsights;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Insights page: the weekly insights and the chat over the user's own logs.
 */
class InsightController extends Controller
{
    /**
     * Show the Insights page and whether an AI provider is configured.
     */
    public function index(WeeklyInsights $insights): Response
    {
        return Inertia::render('insights/Index', [
            'available' => $insights->available(),
        ]);
    }
}
