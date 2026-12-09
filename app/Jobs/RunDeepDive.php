<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AnalysisStatus;
use App\Enums\LinkKind;
use App\Enums\LinkOrigin;
use App\Models\Business;
use App\Models\BusinessLink;
use App\Models\DeepDive;
use App\Services\Analysis\AnalysisFailed;
use App\Services\Analysis\BusinessResearcher;
use App\Services\Analysis\LinkData;
use App\Services\Analysis\ReferenceLibrary;
use App\Services\Analysis\References;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class RunDeepDive implements ShouldQueue
{
    use Queueable;

    /**
     * Inference costs money, so a failed run is left for a person to retry.
     */
    public int $tries = 1;

    public int $timeout = 900;

    public bool $deleteWhenMissingModels = true;

    public DeepDive $deepDive;

    public function __construct(DeepDive $deepDive)
    {
        $this->deepDive = $deepDive;
    }

    /**
     * Record a queued deep dive of the business and send it to the queue.
     */
    public static function start(Business $business, ?int $requestedBy): DeepDive
    {
        $deepDive = $business->deepDives()->create([
            'requested_by' => $requestedBy,
            'status' => AnalysisStatus::Queued,
        ]);

        self::dispatch($deepDive);

        return $deepDive;
    }

    public function handle(BusinessResearcher $researcher, ReferenceLibrary $library): void
    {
        $deepDive = $this->deepDive;

        if ($deepDive->status !== AnalysisStatus::Queued) {
            return;
        }

        $deepDive->update(['status' => AnalysisStatus::Running, 'started_at' => now(), 'error' => null]);

        $business = $deepDive->business;
        $known = $business->links()->orderBy('kind')->orderBy('name')->get();
        $neighbors = Business::query()
            ->whereKeyNot($business->id)
            ->where('address_key', $business->address_key)
            ->orderBy('name')
            ->limit(20)
            ->get(['name'])
            ->map(fn (Business $neighbor): string => $neighbor->name);

        try {
            $result = $researcher->research($business, array_values($known->all()), array_values($neighbors->all()), new References(
                global: $library->global(),
                regional: $library->forState($business->state),
            ));
        } catch (AnalysisFailed $e) {
            $this->markFailed($e->getMessage());

            return;
        }

        DB::transaction(function () use ($deepDive, $business, $known, $result): void {
            $existing = $known->keyBy(fn (BusinessLink $link): string => $link->kind->value.'|'.$link->match_key);

            foreach ($result->links as $link) {
                if ($this->isItself($business, $link)) {
                    continue;
                }

                $this->remember($business, $deepDive, $link, $existing->get($link->kind->value.'|'.$link->matchKey));
            }

            $deepDive->update([
                'status' => AnalysisStatus::Completed,
                'model' => $result->model,
                'summary' => $result->summary,
                'risk_score' => $result->riskScore,
                'concerns' => $result->concerns,
                'usage' => $result->usage,
                'completed_at' => now(),
            ]);
        });
    }

    /**
     * Handle unexpected errors and timeouts so the deep dive never stays "running".
     */
    public function failed(?Throwable $exception): void
    {
        $this->markFailed($exception?->getMessage() ?? 'The deep dive job failed.');
    }

    /**
     * Research naming the business itself, or its own address, adds no connection.
     */
    private function isItself(Business $business, LinkData $link): bool
    {
        return match ($link->kind) {
            LinkKind::Organization => $link->matchKey === $business->name_key,
            LinkKind::Address => $link->matchKey === $business->address_key,
            LinkKind::Person => false,
        };
    }

    /**
     * Store a new link, or refresh an unverified one from earlier research. Links a reviewer
     * verified or a member added stay as they are.
     */
    private function remember(Business $business, DeepDive $deepDive, LinkData $link, ?BusinessLink $existing): void
    {
        $values = [
            'deep_dive_id' => $deepDive->id,
            'role' => $link->role,
            'name' => $link->name,
            'detail' => $link->detail,
            'source_url' => $link->sourceUrl,
            'street' => $link->street,
            'city' => $link->city,
            'state' => $link->state,
            'zip5' => $link->zip5,
        ];

        if ($existing === null) {
            $business->links()->create([
                ...$values,
                'kind' => $link->kind,
                'match_key' => $link->matchKey,
                'origin' => LinkOrigin::Research,
            ]);
        } elseif ($existing->origin === LinkOrigin::Research && $existing->verified_at === null) {
            $existing->update($values);
        }
    }

    private function markFailed(string $message): void
    {
        $this->deepDive->update([
            'status' => AnalysisStatus::Failed,
            'error' => Str::limit($message, 2000),
            'completed_at' => now(),
        ]);
    }
}
