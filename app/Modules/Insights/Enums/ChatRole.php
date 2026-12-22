<?php

namespace App\Modules\Insights\Enums;

/**
 * Who wrote a chat message: the user (a question) or the model (an answer).
 */
enum ChatRole: string
{
    case User = 'user';
    case Assistant = 'assistant';
}
