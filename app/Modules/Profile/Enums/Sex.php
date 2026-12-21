<?php

namespace App\Modules\Profile\Enums;

/**
 * Sex as used by the Mifflin-St Jeor formula.
 */
enum Sex: string
{
    case Male = 'male';
    case Female = 'female';
}
