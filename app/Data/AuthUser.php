<?php

namespace App\Data;

use App\Models\User;

/**
 * The signed-in user as shared with every Inertia page (no password or 2FA secrets).
 */
final readonly class AuthUser
{
    /**
     * @param  int  $id  User id
     * @param  string  $name  Display name
     * @param  string  $email  Email address
     * @param  string|null  $emailVerifiedAt  ISO 8601 timestamp, null while unverified
     * @param  string|null  $locale  Display language, en or ms
     * @param  string  $timezone  IANA time zone name
     * @param  bool  $isAdmin  True only for an active (not disabled) admin
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public ?string $emailVerifiedAt,
        public ?string $locale,
        public string $timezone,
        public bool $isAdmin,
    ) {}

    /**
     * Build from the authenticated user.
     */
    public static function fromUser(User $user): self
    {
        return new self(
            $user->id,
            $user->name,
            $user->email,
            $user->email_verified_at?->toIso8601String(),
            $user->locale,
            $user->timezone,
            $user->isActiveAdmin(),
        );
    }
}
