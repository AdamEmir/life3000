<?php

namespace App\Modules\Admin\Data;

use App\Models\User;

/**
 * One row of the admin users table: who they are and how much they use the app. Never carries their content.
 */
final readonly class AdminUserData
{
    /**
     * @param  string  $joinedAt  ISO 8601
     * @param  ?string  $lastSeenAt  ISO 8601
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public string $joinedAt,
        public ?string $lastSeenAt,
        public bool $verified,
        public bool $twoFactor,
        public bool $isAdmin,
        public bool $disabled,
        public int $meals,
        public int $aiCalls30d,
    ) {}

    /**
     * Build from a user loaded with the meals_count and ai_calls_30d_count counts.
     */
    public static function fromUser(User $user): self
    {
        return new self(
            id: $user->id,
            name: $user->name,
            email: $user->email,
            joinedAt: $user->created_at->toIso8601String(),
            lastSeenAt: $user->last_seen_at?->toIso8601String(),
            verified: $user->email_verified_at !== null,
            twoFactor: $user->two_factor_confirmed_at !== null,
            isAdmin: (bool) $user->is_admin,
            disabled: $user->disabled_at !== null,
            meals: (int) $user->getAttribute('meals_count'),
            aiCalls30d: (int) $user->getAttribute('ai_calls_30d_count'),
        );
    }
}
