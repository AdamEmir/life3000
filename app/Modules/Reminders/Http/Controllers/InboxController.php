<?php

namespace App\Modules\Reminders\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reminders\Data\InboxItemData;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Notifications page behind the bell: the signed-in user's event reminders, newest first.
 */
class InboxController extends Controller
{
    /**
     * Show a page of the user's bell items, then mark all of them read. Items on this visit still carry unread = true.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $items = $user->notifications()
            ->latest('created_at')->latest('id')
            ->paginate((int) config('reminders.inbox_per_page'))
            ->withQueryString()
            ->through(fn ($notification) => InboxItemData::fromNotification($notification, $user));

        $response = Inertia::render('inbox/Index', [
            'items' => $items,
            'hasDevices' => $user->pushSubscriptions()->exists(),
        ]);

        $user->unreadNotifications()->update(['read_at' => now()]);

        return $response;
    }
}
