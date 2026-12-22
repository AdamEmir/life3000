<?php

namespace Tests\Support;

/**
 * A source whose type key breaks the allowed pattern.
 */
class BadTypeReminderSource extends FakeReminderSource
{
    /**
     * A type key with an upper-case letter and a dash, which the registry must refuse.
     */
    public function type(): string
    {
        return 'Bad-Type';
    }
}
