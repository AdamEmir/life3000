<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Admin\Data\AdminUserData;
use App\Modules\Admin\Services\AccountStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The admin page that lists users and lets the owner disable or enable an account.
 */
class UserController extends Controller
{
    /**
     * List users newest first, 25 a page, optionally filtered by ?search= on name or email.
     */
    public function index(Request $request): Response
    {
        $search = trim($request->string('search')->toString());

        $users = User::query()
            ->withCount([
                'meals',
                'llmRequests as ai_calls_30d_count' => fn (Builder $q) => $q->where('created_at', '>=', now()->subDays(30)),
            ])
            ->when($search !== '', function (Builder $q) use ($search): void {
                $like = '%'.addcslashes($search, '\\%_').'%';
                $q->where(fn (Builder $w) => $w->where('name', 'ilike', $like)->orWhere('email', 'ilike', $like));
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (User $user): AdminUserData => AdminUserData::fromUser($user));

        return Inertia::render('admin/Users', [
            'users' => $users,
            'search' => $search,
        ]);
    }

    /**
     * Disable an account. Yourself and other admins are refused.
     */
    public function disable(Request $request, User $user, AccountStatus $status): RedirectResponse
    {
        if ($user->is($request->user()) || $user->is_admin) {
            throw ValidationException::withMessages(['user' => __("You can't disable yourself or another admin.")]);
        }

        $status->disable($user);

        Log::info('Admin disabled an account', ['by' => $request->user()->id, 'user' => $user->id]);

        return back();
    }

    /**
     * Enable an account again.
     */
    public function enable(Request $request, User $user, AccountStatus $status): RedirectResponse
    {
        $status->enable($user);

        Log::info('Admin enabled an account', ['by' => $request->user()->id, 'user' => $user->id]);

        return back();
    }
}
