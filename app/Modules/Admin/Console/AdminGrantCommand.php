<?php

namespace App\Modules\Admin\Console;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Makes a user an admin. The flag is only ever set from the command line.
 */
class AdminGrantCommand extends Command
{
    protected $signature = 'admin:grant {email : Email of the user to make an admin}';

    protected $description = 'Make a user an admin';

    /**
     * Set is_admin for the user with this email.
     */
    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error("No user with email {$email}.");

            return self::FAILURE;
        }

        $user->forceFill(['is_admin' => true])->save();
        $this->info("{$email} is now an admin.");

        return self::SUCCESS;
    }
}
