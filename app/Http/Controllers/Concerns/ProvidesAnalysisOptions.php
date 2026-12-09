<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\ProposalStatus;
use App\Models\Target;
use App\Models\Vector;

/**
 * Active vectors and targets for the "run analysis" pickers, most upvoted first. Each carries its
 * state, so a picker can leave out vectors meant for another state.
 */
trait ProvidesAnalysisOptions
{
    /**
     * @param  Target|null  $for  Only vectors that apply to this target.
     * @return list<array{id: int, label: string, votes_count: int, state: string|null}>
     */
    protected function vectorOptions(?Target $for = null): array
    {
        return array_values(Vector::query()
            ->where('status', ProposalStatus::Active)
            ->when($for, fn ($query, Target $target) => $query->applicableTo($target))
            ->orderByDesc('votes_count')
            ->orderBy('title')
            ->get(['id', 'title', 'votes_count', 'state'])
            ->map(fn (Vector $vector): array => [
                'id' => $vector->id,
                'label' => $vector->title,
                'votes_count' => $vector->votes_count,
                'state' => $vector->state?->value,
            ])
            ->all());
    }

    /**
     * @param  Vector|null  $for  Only targets this vector applies to.
     * @return list<array{id: int, label: string, votes_count: int, state: string|null}>
     */
    protected function targetOptions(?Vector $for = null): array
    {
        return array_values(Target::query()
            ->where('status', ProposalStatus::Active)
            ->when($for?->state, fn ($query, $state) => $query->where('state', $state))
            ->orderByDesc('votes_count')
            ->orderBy('name')
            ->get(['id', 'name', 'votes_count', 'state'])
            ->map(fn (Target $target): array => [
                'id' => $target->id,
                'label' => $target->name,
                'votes_count' => $target->votes_count,
                'state' => $target->state?->value,
            ])
            ->all());
    }
}
