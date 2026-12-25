<?php

namespace App\Modules\Weight\Exceptions;

use RuntimeException;

/**
 * The upload could not be decoded as a safe image.
 */
class UnreadablePhoto extends RuntimeException {}
