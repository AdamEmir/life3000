<?php

namespace App\Modules\Insights\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Insights\Enums\ChatRole;
use App\Modules\Insights\Enums\GenerationStatus;
use App\Modules\Insights\Exceptions\ChatBusy;
use App\Modules\Insights\Http\Requests\SendChatMessageRequest;
use App\Modules\Insights\Models\ChatMessage;
use App\Modules\Insights\Services\ChatThread;
use App\Modules\Insights\Services\WeeklyInsights;
use App\Modules\Llm\Exceptions\LlmRateLimited;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * The chat over the user's own logs: send a question, retry or cancel an answer, clear the chat.
 *
 * Every action answers 404 when no AI provider is configured or the message is not the user's, and redirects to the
 * Insights page, which polls the chat while an answer is pending.
 */
class ChatMessageController extends Controller
{
    /**
     * Store the question and queue its answer.
     *
     * Refused: 404 without a provider; 422 (errors.content) when empty or over 2,000 characters, while another answer
     * is pending, or over the hourly limit.
     *
     * @throws ValidationException
     */
    public function store(SendChatMessageRequest $request, ChatThread $chat): RedirectResponse
    {
        $this->orRefuse('content', fn () => $chat->send($request->user(), $request->question()));

        return to_route('insights.index');
    }

    /**
     * Ask again for a failed answer; any other message is left unchanged.
     *
     * Refused: 404 without a provider or when it is not the user's; 422 (errors.answer) while another answer is
     * pending or over the hourly limit.
     *
     * @throws ValidationException
     */
    public function retry(Request $request, ChatThread $chat, WeeklyInsights $insights, int $message): RedirectResponse
    {
        $answer = $this->message($request, $insights, $message);

        $this->orRefuse('answer', fn () => $chat->retry($answer));

        return to_route('insights.index');
    }

    /**
     * Cancel a pending answer: delete it and its question (the page puts the question back in the box).
     *
     * Refused: 404 without a provider, when it is not the user's or not a pending answer.
     */
    public function destroy(Request $request, ChatThread $chat, WeeklyInsights $insights, int $message): RedirectResponse
    {
        $answer = $this->message($request, $insights, $message);

        abort_unless($answer->role === ChatRole::Assistant && $answer->status === GenerationStatus::Pending, 404);

        $chat->cancel($answer);

        return to_route('insights.index');
    }

    /**
     * Delete the user's whole chat.
     *
     * Refused: 404 without a provider.
     */
    public function clear(Request $request, ChatThread $chat, WeeklyInsights $insights): RedirectResponse
    {
        abort_unless($insights->available(), 404);

        $chat->clear($request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Chat cleared.')]);

        return to_route('insights.index');
    }

    /**
     * The user's message by id; 404 without a provider or when it is not theirs.
     */
    private function message(Request $request, WeeklyInsights $insights, int $id): ChatMessage
    {
        abort_unless($insights->available(), 404);

        return $request->user()->chatMessages()->findOrFail($id);
    }

    /**
     * Run a send or retry, turning a pending answer or the hourly limit into a validation error on $field.
     *
     * @throws ValidationException
     */
    private function orRefuse(string $field, Closure $action): void
    {
        try {
            $action();
        } catch (ChatBusy) {
            throw ValidationException::withMessages([$field => __('Wait for the answer to your last message.')]);
        } catch (LlmRateLimited $e) {
            throw ValidationException::withMessages([
                $field => __("You've sent a lot of messages. Try again in :minutes min.", ['minutes' => $e->minutes()]),
            ]);
        }
    }
}
