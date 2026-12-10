<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\BusinessOrigin;
use App\Models\Business;
use App\Models\User;

/**
 * Businesses come from public records, members and research, so every member sees them and can
 * upvote the ones they want looked into. Contributors and admins add businesses and connections;
 * research costs money, so only admins start it. Turning one into a target is governed by the
 * target policy.
 */
class BusinessPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->is_admin || $user->is_contributor;
    }

    public function research(User $user, Business $business): bool
    {
        return $user->is_admin;
    }

    /**
     * See deep dive summaries and concerns, which are AI output no reviewer has checked.
     */
    public function viewResearch(User $user, Business $business): bool
    {
        return $user->is_admin;
    }

    public function addLink(User $user, Business $business): bool
    {
        return $user->is_admin || $user->is_contributor;
    }

    public function vote(User $user, Business $business): bool
    {
        return $business->flag_count > 0 || $business->target_id !== null || $business->origin !== BusinessOrigin::Screening;
    }
}
