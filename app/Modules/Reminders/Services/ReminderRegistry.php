<?php

namespace App\Modules\Reminders\Services;

use App\Modules\Reminders\Contracts\ReminderSource;
use Illuminate\Contracts\Container\Container;
use LogicException;

/**
 * The reminder sources listed in config('reminders.sources'), built and checked when first asked.
 */
class ReminderRegistry
{
    /** @var list<ReminderSource>|null */
    private ?array $sources = null;

    public function __construct(private readonly Container $container) {}

    /**
     * Every source, in config order.
     *
     * @return list<ReminderSource>
     *
     * @throws LogicException when a class is not a ReminderSource, a type key is malformed or used twice
     */
    public function all(): array
    {
        return $this->sources ??= $this->build();
    }

    /**
     * The source with this type key, or null.
     */
    public function find(string $type): ?ReminderSource
    {
        foreach ($this->all() as $source) {
            if ($source->type() === $type) {
                return $source;
            }
        }

        return null;
    }

    /**
     * @return list<ReminderSource>
     */
    private function build(): array
    {
        $sources = [];
        $types = [];

        foreach ((array) config('reminders.sources') as $class) {
            if (! is_string($class) || ! is_a($class, ReminderSource::class, true)) {
                throw new LogicException(sprintf('Reminder source [%s] must implement %s.', is_string($class) ? $class : get_debug_type($class), ReminderSource::class));
            }

            $source = $this->container->make($class);
            $type = $source->type();

            if (preg_match('/^[a-z][a-z0-9_]{1,39}$/', $type) !== 1) {
                throw new LogicException("Reminder source [{$class}] has an invalid type [{$type}].");
            }

            if (isset($types[$type])) {
                throw new LogicException("Reminder type [{$type}] is registered twice.");
            }

            $types[$type] = true;
            $sources[] = $source;
        }

        return $sources;
    }
}
