<?php

declare(strict_types=1);

namespace App\Services\Businesses;

use RuntimeException;

/**
 * A public dataset could not be read whole: a download stopped early, a file changed shape, or a
 * service answered with an error. Screening stops, since a partial picture would drop businesses.
 */
class DatasetUnreadable extends RuntimeException
{
    //
}
