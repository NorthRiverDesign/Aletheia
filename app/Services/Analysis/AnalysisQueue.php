<?php

declare(strict_types=1);

namespace App\Services\Analysis;

use App\Enums\AnalysisStatus;
use App\Jobs\RunAnalysis;
use App\Models\Analysis;
use App\Models\Target;
use App\Models\User;
use App\Models\Vector;
use Illuminate\Support\Collection;

/**
 * Queues analyses of one target. Pairings already running or analyzed within the cooldown are
 * skipped, so the same lookups aren't paid for twice.
 */
class AnalysisQueue
{
    /**
     * @param  Collection<int, Vector>  $vectors
     * @return array{queued: list<Analysis>, blocked: list<Analysis>} What was queued, and the runs that held back the rest.
     */
    public function queue(Target $target, Collection $vectors, User $requester): array
    {
        $blocking = Analysis::query()
            ->where('target_id', $target->id)
            ->blockingRerun()
            ->latest('id')
            ->get()
            ->unique('vector_id')
            ->keyBy('vector_id');

        $queued = [];
        $blocked = [];

        foreach ($vectors as $vector) {
            if ($blocking->has($vector->id)) {
                $blocked[] = $blocking->get($vector->id);

                continue;
            }

            $analysis = Analysis::create([
                'vector_id' => $vector->id,
                'target_id' => $target->id,
                'requested_by' => $requester->id,
                'status' => AnalysisStatus::Queued,
            ]);

            RunAnalysis::dispatch($analysis);

            $queued[] = $analysis;
        }

        return ['queued' => $queued, 'blocked' => $blocked];
    }
}
