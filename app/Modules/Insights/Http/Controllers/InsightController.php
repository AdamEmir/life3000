<?php

namespace App\Modules\Insights\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Insights\Data\ChatMessageData;
use App\Modules\Insights\Models\ChatMessage;
use App\Modules\Insights\Services\ChatThread;
use App\Modules\Insights\Services\WeeklyInsights;
use App\Modules\Llm\Exceptions\LlmRateLimited;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Insights page: the weekly insights and the chat over the user's own logs.
 */
class InsightController extends Controller
{
    /**
     * Show the Insights page.
     *
     * Props: available (whether an AI provider is configured); thisWeek (ThisWeekData: the last complete local week,
     * its insight, and without one why: upcoming or too_few_days), earlier (list of InsightData: ready insights of older weeks, newest first) and chat (list of
     * ChatMessageData: the newest insights.chat_shown messages, oldest first). Stale pending rows are reported failed
     * first. thisWeek, earlier and chat are closures, so a partial reload evaluates only what it asks for. Everything
     * is read through the signed-in user's relations.
     */
    public function index(Request $request, WeeklyInsights $insights, ChatThread $chat): Response
    {
        $user = $request->user();

        return Inertia::render('insights/Index', [
            'available' => $insights->available(),
            'thisWeek' => fn () => $insights->thisWeek($user, CarbonImmutable::now()),
            'earlier' => fn () => $insights->earlier($user, CarbonImmutable::now()),
            'chat' => function () use ($user, $chat) {
                $chat->refresh($user, CarbonImmutable::now());

                return $user->chatMessages()
                    ->orderByDesc('id')
                    ->limit((int) config('insights.chat_shown'))
                    ->get()
                    ->reverse()
                    ->map(fn (ChatMessage $message): ChatMessageData => ChatMessageData::fromMessage($message))
                    ->values()
                    ->all();
            },
        ]);
    }

    /**
     * Write a failed insight again; any other insight is left unchanged.
     *
     * Refused: 404 without a provider (checked first) or when it is not the user's; 422 (errors.retry) when the day's
     * retries are used up.
     *
     * @throws ValidationException
     */
    public function retry(Request $request, WeeklyInsights $insights, int $insight): RedirectResponse
    {
        abort_unless($insights->available(), 404);

        $model = $request->user()->insights()->findOrFail($insight);

        try {
            $insights->retry($model);
        } catch (LlmRateLimited) {
            throw ValidationException::withMessages([
                'retry' => __("You've used today's retries. Try again tomorrow."),
            ]);
        }

        return to_route('insights.index');
    }
}
