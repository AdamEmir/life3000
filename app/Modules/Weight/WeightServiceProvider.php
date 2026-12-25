<?php

namespace App\Modules\Weight;

use App\Models\User;
use App\Modules\Weight\Services\ProgressPhotoStore;
use Illuminate\Support\ServiceProvider;

/**
 * Removes a deleted account's progress photo files (the rows go with the foreign key).
 */
class WeightServiceProvider extends ServiceProvider
{
    /**
     * Delete the user's encrypted photo files when the account is deleted.
     */
    public function boot(): void
    {
        User::deleted(fn (User $user) => app(ProgressPhotoStore::class)->deleteAllFor($user->id));
    }
}
