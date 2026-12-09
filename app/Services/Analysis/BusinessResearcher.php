<?php

declare(strict_types=1);

namespace App\Services\Analysis;

use App\Models\Business;
use App\Models\BusinessLink;

/**
 * Researches one business: who is behind it, what it is tied to, and what looks wrong.
 */
interface BusinessResearcher
{
    /**
     * @param  list<BusinessLink>  $known  Links already recorded for the business.
     * @param  list<string>  $neighbors  Other businesses Aletheia holds at the same address.
     *
     * @throws AnalysisFailed
     */
    public function research(Business $business, array $known, array $neighbors, References $references): DeepDiveResult;
}
