<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Services\AiUsage;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The admin page that shows how the AI has been doing: calls, failures and speed per task.
 */
class AiUsageController extends Controller
{
    /**
     * Show the usage for ?period= (24h, 7d or 30d; anything else is 7d).
     */
    public function index(Request $request, AiUsage $usage): Response
    {
        $data = $usage->forPeriod($request->string('period')->toString(), CarbonImmutable::now());

        return Inertia::render('admin/AiUsage', [
            'period' => $data->period,
            'usage' => $data,
        ]);
    }
}
