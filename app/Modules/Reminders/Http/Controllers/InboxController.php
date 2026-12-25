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
     * Show a page of the user's bell items, then mark every item created up to the start of the request read, so one that arrives meanwhile stays unread. Items on this visit still carry unread = true.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $readUpTo = now();

        $items = $user->notifications()
            ->latest('created_at')->latest('id')
            ->paginate((int) config('reminders.inbox_per_page'))
            ->withQueryString()
            ->through(fn ($notification) => InboxItemData::fromNotification($notification, $user));

        $response = Inertia::render('inbox/Index', [
            'items' => $items,
            'hasDevices' => $user->pushSubscriptions()->exists(),
        ]);

        $user->unreadNotifications()->where('created_at', '<=', $readUpTo)->update(['read_at' => now()]);

        return $response;
    }
}
