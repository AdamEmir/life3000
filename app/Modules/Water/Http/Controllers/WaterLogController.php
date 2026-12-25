<?php

namespace App\Modules\Water\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Water\Http\Requests\StoreWaterLogRequest;
use App\Modules\Water\Http\Requests\WaterDayRequest;
use App\Modules\Water\Models\WaterLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Water by the glass: add a glass, undo one by its key, remove the day's newest.
 */
class WaterLogController extends Controller
{
    /**
     * Log one glass (250 ml) on a day. A retried tap (same client_key) stores nothing more.
     *
     * Refused: 422 on date for a day outside 2000-01-01 to the user's today, and for a 41st glass on one day.
     * No toast is flashed: the client shows its own Undo toast.
     */
    public function store(StoreWaterLogRequest $request): RedirectResponse
    {
        $user = $request->user();
        $key = $request->string('client_key')->toString();
        $date = $request->string('date')->toString();

        if (! $user->waterLogs()->where('client_key', $key)->exists()
            && $user->waterLogs()->whereDate('drunk_on', $date)->count() >= WaterLog::MAX_PER_DAY) {
            throw ValidationException::withMessages([
                'date' => __('You can log up to :count glasses a day.', ['count' => WaterLog::MAX_PER_DAY]),
            ]);
        }

        $user->waterLogs()->createOrFirst(['client_key' => $key], ['drunk_on' => $date, 'ml' => WaterLog::GLASS_ML]);

        return back();
    }

    /**
     * Undo one glass by its client key; nothing happens when the user has no such glass.
     */
    public function destroy(Request $request, string $clientKey): RedirectResponse
    {
        $request->user()->waterLogs()->where('client_key', $clientKey)->delete();

        return back();
    }

    /**
     * Remove the newest glass of a day (?date=Y-m-d); nothing happens when the day has none.
     */
    public function destroyLast(WaterDayRequest $request): RedirectResponse
    {
        $user = $request->user();
        $last = $user->waterLogs()->whereDate('drunk_on', $request->string('date')->toString())->orderByDesc('id')->first();

        if ($last !== null) {
            $user->waterLogs()->whereKey($last->id)->delete();
        }

        return back();
    }
}
