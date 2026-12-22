<?php

namespace Tests\Support;

/**
 * A source whose type key breaks the allowed pattern.
 */
class BadTypeReminderSource extends FakeReminderSource
{
    public function type(): string
    {
        return 'Bad-Type';
    }
}
