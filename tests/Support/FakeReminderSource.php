<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Reminders\Contracts\ReminderSource;
use App\Modules\Reminders\Data\Reminder;
use App\Modules\Reminders\Enums\ReminderKind;
use Carbon\CarbonImmutable;
use Closure;
use RuntimeException;

/**
 * A reminder source the tests steer through static properties. Call reset() in each test's beforeEach.
 */
class FakeReminderSource implements ReminderSource
{
    public static ReminderKind $kind = ReminderKind::Event;

    public static bool $defaultEnabled = true;

    public static ?string $defaultTime = null;

    /**
     * What due() returns, or a closure due() calls (so __() runs inside the user's locale).
     *
     * @var list<Reminder>|Closure(): list<Reminder>
     */
    public static array|Closure $due = [];

    public static bool $failSummary = false;

    /**
     * Back to an enabled event source with nothing due.
     */
    public static function reset(): void
    {
        self::$kind = ReminderKind::Event;
        self::$defaultEnabled = true;
        self::$defaultTime = null;
        self::$due = [];
        self::$failSummary = false;
    }

    /**
     * {@inheritDoc}
     */
    public function type(): string
    {
        return 'fake';
    }

    /**
     * {@inheritDoc}
     */
    public function kind(): ReminderKind
    {
        return self::$kind;
    }

    /**
     * {@inheritDoc}
     */
    public function label(): string
    {
        return __('Engine oil');
    }

    /**
     * {@inheritDoc}
     */
    public function description(): string
    {
        return 'A test reminder';
    }

    /**
     * {@inheritDoc}
     */
    public function defaultEnabled(): bool
    {
        return self::$defaultEnabled;
    }

    /**
     * {@inheritDoc}
     */
    public function defaultTime(): ?string
    {
        return self::$defaultTime;
    }

    /**
     * {@inheritDoc}
     */
    public function due(User $user, CarbonImmutable $localNow): array
    {
        return self::$due instanceof Closure ? (self::$due)() : self::$due;
    }

    /**
     * {@inheritDoc}
     */
    public function summary(array $reminders): Reminder
    {
        if (self::$failSummary) {
            throw new RuntimeException('Summary failed.');
        }

        return new Reminder('summary', '', count($reminders).' things', 'Body', '/x');
    }
}
