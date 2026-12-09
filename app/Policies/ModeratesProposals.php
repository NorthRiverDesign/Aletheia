<?php

namespace App\Policies;

use App\Enums\ProposalStatus;
use App\Models\Target;
use App\Models\User;
use App\Models\Vector;

/**
 * Shared rules for community-managed catalog entries: everyone votes,
 * contributors and admins propose, authors can revise their own suggestion
 * until it is reviewed, and admins moderate everything. Keeping proposals to a
 * tier admins grant keeps spam and bad actors out of the catalog.
 */
trait ModeratesProposals
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Vector|Target $entry): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->is_admin || $user->is_contributor;
    }

    public function update(User $user, Vector|Target $entry): bool
    {
        return $user->is_admin
            || ($entry->user_id === $user->id && $entry->status === ProposalStatus::Proposed);
    }

    public function moderate(User $user): bool
    {
        return $user->is_admin;
    }

    public function delete(User $user, Vector|Target $entry): bool
    {
        return $user->is_admin;
    }

    public function vote(User $user, Vector|Target $entry): bool
    {
        return $entry->status->acceptsVotes();
    }
}
