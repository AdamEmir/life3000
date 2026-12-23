<?php

namespace App\Modules\Admin\Console;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Removes admin from a user, but never from the last admin.
 */
class AdminRevokeCommand extends Command
{
    protected $signature = 'admin:revoke {email : Email of the admin to demote}';

    protected $description = 'Remove admin from a user (refuses the last admin)';

    /**
     * Clear is_admin for the user with this email.
     */
    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error("No user with email {$email}.");

            return self::FAILURE;
        }

        if ($user->is_admin && User::query()->where('is_admin', true)->count() <= 1) {
            $this->error("{$email} is the only admin; grant another admin first.");

            return self::FAILURE;
        }

        $user->forceFill(['is_admin' => false])->save();
        $this->info("{$email} is no longer an admin.");

        return self::SUCCESS;
    }
}
