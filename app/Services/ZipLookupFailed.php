<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * The Census ZIP code service answered, but not with ZIP code areas.
 */
class ZipLookupFailed extends RuntimeException
{
    //
}
