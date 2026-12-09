<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Business;
use App\Models\User;

/**
 * Flagged businesses come from public records, so every member sees them and can upvote the ones
 * they want looked into. Turning one into a target is governed by the target policy.
 */
class BusinessPolicy
{
    public function vote(User $user, Business $business): bool
    {
        return $business->flag_count > 0 || $business->target_id !== null;
    }
}
