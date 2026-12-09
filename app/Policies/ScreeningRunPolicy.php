<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * A screening downloads gigabytes of public data, so only admins start one. Everyone sees runs in
 * progress, so members know data is on its way.
 */
class ScreeningRunPolicy
{
    public function create(User $user): bool
    {
        return $user->is_admin;
    }
}
