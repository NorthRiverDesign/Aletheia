<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\BusinessOrigin;
use App\Enums\LinkKind;
use App\Enums\ProposalStatus;
use App\Enums\ScreeningRule;
use App\Enums\TargetType;
use App\Enums\UsState;
use App\Http\Requests\StoreBusinessRequest;
use App\Http\Resources\BusinessLinkResource;
use App\Http\Resources\BusinessResource;
use App\Http\Resources\DeepDiveResource;
use App\Jobs\RunDeepDive;
use App\Models\Analysis;
use App\Models\Business;
use App\Models\BusinessLink;
use App\Models\Finding;
use App\Models\Target;
use App\Models\Vector;
use App\Services\Analysis\AnalysisQueue;
use App\Services\Businesses\BusinessConnections;
use App\Services\Businesses\BusinessIntake;
use Illuminate\Database\Eloquent\Builder;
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
     * Every business Aletheia holds, most flagged first, searchable and filterable.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Business::class);

        $user = $request->user();
        $search = trim($request->string('search')->toString());
        $state = UsState::tryFrom($request->string('state')->toString());
        $rule = ScreeningRule::tryFrom($request->string('rule')->toString());
        $origin = BusinessOrigin::tryFrom($request->string('origin')->toString());
        $sort = in_array($request->string('sort')->toString(), ['votes', 'newest', 'name'], true) ? $request->string('sort')->toString() : 'flags';
        $isReviewer = $user->can('viewAny', Finding::class);
        // Reviewers find what research recorded that nobody has checked yet.
        $unverified = $isReviewer && $request->boolean('unverified');

        $businesses = Business::query()
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('name', "%{$search}%")
                ->orWhereLike('address', "%{$search}%")
                ->orWhereLike('city', "%{$search}%")))
            ->when($state, fn (Builder $query, UsState $state) => $query->where('state', $state))
            ->when($rule, fn (Builder $query, ScreeningRule $rule) => $query->whereJsonContains('rules', $rule->value))
            ->when($origin, fn (Builder $query, BusinessOrigin $origin) => $query->where('origin', $origin))
            ->when($unverified, fn (Builder $query) => $query->whereHas('links', fn (Builder $query) => $query->whereNull('verified_at')))
            ->withVoteFrom($user)
            ->when($isReviewer, fn (Builder $query) => $query->with('latestDeepDive'))
            ->when($sort === 'flags', fn (Builder $query) => $query->orderByDesc('flag_count')->orderByDesc('votes_count'))
            ->when($sort === 'votes', fn (Builder $query) => $query->orderByDesc('votes_count'))
            ->when($sort === 'newest', fn (Builder $query) => $query->latest())
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Business $business) => BusinessResource::make($business)->resolve($request));

        return Inertia::render('businesses/Index', [
            'businesses' => $businesses,
            'filters' => [
                'search' => $search,
                'state' => $state?->value,
                'rule' => $rule?->value,
                'origin' => $origin?->value,
                'unverified' => $unverified,
                'sort' => $sort,
            ],
            'rules' => ScreeningRule::options(),
            'origins' => BusinessOrigin::options(),
            'states' => UsState::options(),
            'can' => [
                'create' => $user->can('create', Business::class),
                'research' => $isReviewer,
            ],
        ]);
    }

    /**
     * Add a business someone wants looked at. One already held opens instead of being added twice.
     */
    public function store(StoreBusinessRequest $request, BusinessIntake $intake): RedirectResponse
    {
        Gate::authorize('create', Business::class);

        $user = $request->user();
        ['business' => $business, 'created' => $created] = $intake->add($request->business(), BusinessOrigin::Member, $user);

        if (! $created) {
            Inertia::flash('toast', ['type' => 'info', 'message' => __(':name is already in Aletheia.', ['name' => $business->name])]);

            return to_route('businesses.show', $business);
        }

        $researching = $request->boolean('deep_dive') && $user->can('research', $business);

        if ($researching) {
            RunDeepDive::start($business, $user->id);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => implode(' ', array_filter([
            __('Added :name.', ['name' => $business->name]),
            $business->latitude === null ? __("Its address couldn't be placed on the map.") : null,
            $researching ? __('A deep dive is queued.') : null,
        ]))]);

        return to_route('businesses.show', $business);
    }

    /**
     * A business: the patterns it matched and why, its public records, the people, organizations
     * and addresses tied to it, what it connects to, and for reviewers its AI research.
     */
    public function show(Request $request, Business $business, BusinessConnections $connections): Response
    {
        $user = $request->user();
        $business->load(['target:id,name,status', 'adder:id,name'])->loadExists(['votes as has_voted' => fn ($query) => $query->where('user_id', $user->id)]);
        $canPropose = $user->can('create', Target::class);
        $links = $business->links()->visibleTo($user)->orderBy('kind')->orderByRaw('verified_at is null')->orderBy('name')->get();
        $organizations = $links->where('kind', LinkKind::Organization);
        $heldIds = Business::query()->whereIn('name_key', $organizations->pluck('match_key'))->pluck('id', 'name_key');

        return Inertia::render('businesses/Show', [
            'business' => [
                ...BusinessResource::make($business)->resolve($request),
                'records' => $business->records,
                'notes' => $business->notes,
                'adder' => $business->adder?->name,
            ],
            'rules' => ScreeningRule::details(),
            'connections' => $connections->flagged($business),
            'links' => BusinessLinkResource::collection($links)->resolve($request),
            // Organizations named here that Aletheia already holds, by link, so their rows open them.
            'held' => $organizations
                ->filter(fn (BusinessLink $link): bool => $heldIds->has($link->match_key))
                ->mapWithKeys(fn (BusinessLink $link): array => [$link->id => $heldIds->get($link->match_key)])
                ->all(),
            'linked' => $connections->linked($business, $user),
            'deepDive' => $user->can('viewResearch', $business) ? fn (): ?array => $this->latestDeepDive($business, $request) : null,
            'kinds' => LinkKind::options(),
            'states' => UsState::options(),
            'target' => $business->target === null ? null : [
                'id' => $business->target->id,
                'name' => $business->target->name,
                'status' => ['value' => $business->target->status->value, 'label' => $business->target->status->label()],
            ],
            'leads' => $user->can('viewAny', Finding::class) ? $connections->leads($business) : null,
            // Members see what has already been gathered; live lookups are for those who can act on them.
            'awards' => $canPropose ? Inertia::defer(fn (): array => $this->awards($business, $connections)) : null,
            'can' => [
                'investigate' => $canPropose,
                'analyze' => $user->can('create', Analysis::class),
                'research' => $user->can('research', $business),
                'addLink' => $user->can('addLink', $business),
                'reviewLinks' => $user->can('review', BusinessLink::class),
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

    /**
     * The newest deep dive of the business, whatever its status.
     *
     * @return array<string, mixed>|null
     */
    private function latestDeepDive(Business $business, Request $request): ?array
    {
        $latest = $business->deepDives()->with('requester:id,name')->latest('id')->first();

        return $latest === null ? null : DeepDiveResource::make($latest)->resolve($request);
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
