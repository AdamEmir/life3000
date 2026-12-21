<?php

namespace App\Enums;

/**
 * Display languages the app is translated into (lang/{value}.json).
 */
enum Locale: string
{
    case En = 'en';
    case Ms = 'ms';
}
