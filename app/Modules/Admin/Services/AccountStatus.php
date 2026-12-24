<?php

namespace App\Modules\Admin\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Disables and re-enables user accounts.
 */
class AccountStatus
{
    /**
     * Disable the account: end every session and remembered login so it is signed out everywhere.
     */
    public function disable(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $user->forceFill(['disabled_at' => now(), 'remember_token' => null])->saveQuietly();
            DB::table('sessions')->where('user_id', $user->id)->delete();
        });
    }

    /**
     * Enable the account again.
     */
    public function enable(User $user): void
    {
        $user->forceFill(['disabled_at' => null])->saveQuietly();
    }
}
