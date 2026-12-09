<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AnalysisStatus;
use App\Enums\FindingStatus;
use App\Enums\ProposalStatus;
use App\Http\Resources\AnalysisResource;
use App\Http\Resources\BusinessResource;
use App\Http\Resources\FindingResource;
use App\Http\Resources\TargetResource;
use App\Http\Resources\VectorResource;
use App\Models\Analysis;
use App\Models\Business;
use App\Models\Finding;
use App\Models\Target;
use App\Models\User;
use App\Models\Vector;
use Illuminate\Http\Request;

/**
 * What the community wants looked at next and, for reviewers, what is running and the top leads.
 */
class PlatformOverview
{
    private const LIST_LIMIT = 5;

    /**
     * @return array{
     *     stats: array{vectors: int, targets: int, proposals: int, pending_findings: int|null, high_risk_findings: int|null},
     *     live: array{places: int, searches: int|null, searched_places: int|null, new_leads: int|null},
     *     proposedVectors: array<int, array<mixed>>,
     *     proposedTargets: array<int, array<mixed>>,
     *     wantedBusinesses: array<int, array<mixed>>,
     *     topFindings: array<int, array<mixed>>,
     *     recentAnalyses: array<int, array<mixed>>,
     * }
     */
    public function for(User $user, Request $request): array
    {
        $isReviewer = $user->can('viewAny', Finding::class);
        $inProgress = [AnalysisStatus::Queued, AnalysisStatus::Running];

        return [
            'stats' => [
                'vectors' => Vector::where('status', ProposalStatus::Active)->count(),
                'targets' => Target::where('status', ProposalStatus::Active)->count(),
                'proposals' => Vector::where('status', ProposalStatus::Proposed)->count()
                    + Target::where('status', ProposalStatus::Proposed)->count(),
                'pending_findings' => $isReviewer ? Finding::where('status', FindingStatus::Pending)->count() : null,
                'high_risk_findings' => $isReviewer ? Finding::where('status', FindingStatus::Pending)->where('risk_score', '>=', 75)->count() : null,
            ],
            // Search and lead counts are for reviewers only.
            'live' => [
                'places' => Target::query()
                    ->where('status', ProposalStatus::Active)
                    ->whereNotNull('latitude')
                    ->whereNotNull('longitude')
                    ->count(),
                'searches' => $isReviewer ? Analysis::whereIn('status', $inProgress)->count() : null,
                'searched_places' => $isReviewer ? Analysis::whereIn('status', $inProgress)->distinct()->count('target_id') : null,
                'new_leads' => $isReviewer
                    ? Finding::where('status', '!=', FindingStatus::Dismissed)->where('created_at', '>=', now()->subDay())->count()
                    : null,
            ],
            'proposedVectors' => Vector::query()
                ->where('status', ProposalStatus::Proposed)
                ->withVoteFrom($user)
                ->orderByDesc('votes_count')
                ->latest('id')
                ->limit(self::LIST_LIMIT)
                ->get()
                ->map(fn (Vector $vector) => VectorResource::make($vector)->resolve($request))
                ->all(),
            'proposedTargets' => Target::query()
                ->where('status', ProposalStatus::Proposed)
                ->withVoteFrom($user)
                ->orderByDesc('votes_count')
                ->latest('id')
                ->limit(self::LIST_LIMIT)
                ->get()
                ->map(fn (Target $target) => TargetResource::make($target)->resolve($request))
                ->all(),
            'wantedBusinesses' => Business::query()
                ->flagged()
                ->whereNull('target_id')
                ->where('votes_count', '>', 0)
                ->withVoteFrom($user)
                ->orderByDesc('votes_count')
                ->orderByDesc('flag_count')
                ->limit(self::LIST_LIMIT)
                ->get()
                ->map(fn (Business $business) => BusinessResource::make($business)->resolve($request))
                ->all(),
            'topFindings' => $isReviewer
                ? Finding::query()
                    ->with(['vector', 'target', 'latestVerification'])
                    ->where('status', FindingStatus::Pending)
                    ->orderByDesc('risk_score')
                    ->latest('id')
                    ->limit(self::LIST_LIMIT)
                    ->get()
                    ->map(fn (Finding $finding) => FindingResource::make($finding)->resolve($request))
                    ->all()
                : [],
            'recentAnalyses' => $isReviewer
                ? Analysis::query()
                    ->with(['vector', 'target'])
                    ->withCount('findings')
                    ->withMax('findings', 'risk_score')
                    ->latest('id')
                    ->limit(self::LIST_LIMIT)
                    ->get()
                    ->map(fn (Analysis $analysis) => AnalysisResource::make($analysis)->resolve($request))
                    ->all()
                : [],
        ];
    }
}
