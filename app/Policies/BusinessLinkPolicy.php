<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\BusinessLink;
use App\Models\User;

/**
 * Reviewers confirm or remove what research and members recorded. Contributors and admins track
 * organizations a link names, but only links they can see: tracking publishes the organization.
 */
class BusinessLinkPolicy
{
    public function review(User $user): bool
    {
        return $user->is_admin;
    }

    public function update(User $user, BusinessLink $link): bool
    {
        return $user->is_admin;
    }

    public function delete(User $user, BusinessLink $link): bool
    {
        return $user->is_admin;
    }

    public function track(User $user, BusinessLink $link): bool
    {
        return ($user->is_admin || $user->is_contributor) && $link->isVisibleTo($user);
    }
}
