<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ProposalStatus;
use App\Enums\ScreeningRule;
use App\Enums\TargetType;
use App\Http\Resources\BusinessResource;
use App\Models\Analysis;
use App\Models\Business;
use App\Models\Finding;
use App\Models\Target;
use App\Models\Vector;
use App\Services\Analysis\AnalysisQueue;
use App\Services\Businesses\BusinessConnections;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class BusinessController extends Controller
{
    /**
     * A flagged business: the patterns it matched and why, its public records, and what it is
     * connected to.
     */
    public function show(Request $request, Business $business, BusinessConnections $connections): Response
    {
        $business->load('target:id,name,status')->loadExists(['votes as has_voted' => fn ($query) => $query->where('user_id', $request->user()->id)]);
        $canPropose = $request->user()->can('create', Target::class);

        return Inertia::render('businesses/Show', [
            'business' => [...BusinessResource::make($business)->resolve($request), 'records' => $business->records],
            'rules' => ScreeningRule::details(),
            'connections' => $connections->flagged($business),
            'target' => $business->target === null ? null : [
                'id' => $business->target->id,
                'name' => $business->target->name,
                'status' => ['value' => $business->target->status->value, 'label' => $business->target->status->label()],
            ],
            'leads' => $request->user()->can('viewAny', Finding::class) ? $connections->leads($business) : null,
            // Members see what has already been gathered; live lookups are for those who can act on them.
            'awards' => $canPropose ? Inertia::defer(fn (): array => $this->awards($business, $connections)) : null,
            'can' => [
                'investigate' => $canPropose,
                'analyze' => $request->user()->can('create', Analysis::class),
            ],
        ]);
    }

    /**
     * Make the business a target, or open the one already made, and for reviewers queue the
     * vectors its flags point to. Members' targets wait for review like any other suggestion.
     */
    public function investigate(Request $request, Business $business, AnalysisQueue $queue): RedirectResponse
    {
        Gate::authorize('create', Target::class);

        $user = $request->user();
        $target = $business->target ?? $this->targetFor($business, $request);

        if ($target->status !== ProposalStatus::Active || $user->cannot('create', Analysis::class)) {
            Inertia::flash('toast', ['type' => 'success', 'message' => $target->status === ProposalStatus::Active
                ? __(':name is a target. Reviewers decide what to check there.', ['name' => $target->name])
                : __('Thanks! :name was suggested as a target and waits for review.', ['name' => $target->name])]);

            return to_route('targets.show', $target);
        }

        $titles = array_values(array_unique(array_map(fn (ScreeningRule $rule): string => $rule->vectorTitle(), $business->rules())));
        $vectors = Vector::query()->where('status', ProposalStatus::Active)->whereIn('title', $titles)->applicableTo($target)->get();

        if ($vectors->isEmpty()) {
            Inertia::flash('toast', ['type' => 'info', 'message' => __('No active vector matches these flags, so nothing was queued. Run any vector from the target page.')]);

            return to_route('targets.show', $target);
        }

        ['queued' => $queued, 'blocked' => $blocked] = $queue->queue($target, $vectors, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('{0} Already being checked: nothing new to queue.|{1} Queued 1 analysis of the flagged pattern.|[2,*] Queued :count analyses of the flagged patterns.', count($queued))
            .($queued !== [] && $blocked !== [] ? ' '.trans_choice('{1} Skipped 1 checked recently.|[2,*] Skipped :count checked recently.', count($blocked)) : '')]);

        return to_route('targets.show', $target);
    }

    private function targetFor(Business $business, Request $request): Target
    {
        $target = new Target([
            'name' => $business->name,
            'type' => TargetType::Organization,
            'region' => $business->city !== null ? Str::title(Str::lower($business->city)) : null,
            'state' => $business->state,
            'description' => $business->investigationSummary(),
            'latitude' => $business->latitude,
            'longitude' => $business->longitude,
        ]);
        $target->user_id = $request->user()->id;
        $target->status = $request->user()->can('moderate', Target::class) ? ProposalStatus::Active : ProposalStatus::Proposed;
        $target->save();

        $business->update(['target_id' => $target->id]);

        return $target;
    }

    /**
     * The live award lookup. A failure is shown on the page rather than failing it.
     *
     * @return array{status: 'loaded'|'failed', awards: list<array{recipient_id: string, name: string, kind: string, amount_cents: int}>}
     */
    private function awards(Business $business, BusinessConnections $connections): array
    {
        try {
            return ['status' => 'loaded', 'awards' => $connections->federalAwards($business)];
        } catch (ConnectionException|RequestException $exception) {
            report($exception);

            return ['status' => 'failed', 'awards' => []];
        }
    }
}
