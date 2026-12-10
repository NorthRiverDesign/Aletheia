<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AnalysisStatus;
use App\Enums\BusinessOrigin;
use App\Enums\FindingStatus;
use App\Enums\ProposalStatus;
use App\Models\Analysis;
use App\Models\Business;
use App\Models\BusinessLink;
use App\Models\DeepDive;
use App\Models\Finding;
use App\Models\ReferenceSource;
use App\Models\ScreeningRun;
use App\Models\Target;
use App\Models\User;
use App\Models\Vector;
use App\Models\Verification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The state of the platform for its administrators: whether background work is flowing, what AI
 * runs cost, what failed, what waits for review, and who is here.
 */
class AdminOverview
{
    /** How far back AI usage is totaled. */
    public const USAGE_DAYS = 30;

    private const FAILURES_SHOWN = 8;

    /**
     * @return array<string, mixed>
     */
    public function for(CarbonImmutable $now): array
    {
        return [
            'queue' => $this->queue($now),
            'ai' => $this->ai($now),
            'failures' => $this->failures(),
            'backlog' => [
                'proposed_vectors' => Vector::query()->where('status', ProposalStatus::Proposed)->count(),
                'proposed_targets' => Target::query()->where('status', ProposalStatus::Proposed)->count(),
                'pending_findings' => Finding::query()->where('status', FindingStatus::Pending)->count(),
                'unverified_links' => BusinessLink::query()->whereNull('verified_at')->count(),
                'unverified_references' => ReferenceSource::query()->whereNull('verified_at')->count(),
            ],
            'businesses' => [
                'total' => Business::query()->count(),
                'flagged' => Business::query()->flagged()->count(),
                'added' => Business::query()->where('origin', BusinessOrigin::Member)->count(),
                'researched' => Business::query()->whereHas('deepDives', fn ($query) => $query->where('status', AnalysisStatus::Completed))->count(),
            ],
            'members' => [
                'total' => User::query()->whereNull('banned_at')->count(),
                'admins' => User::query()->where('is_admin', true)->count(),
                'contributors' => User::query()->where('is_contributor', true)->whereNull('banned_at')->count(),
                'banned' => User::query()->whereNotNull('banned_at')->count(),
                'new_this_week' => User::query()->where('created_at', '>=', $now->subWeek())->count(),
            ],
        ];
    }

    /**
     * Jobs waiting and failed. Only the database queue can be inspected from here.
     *
     * @return array{driver: string, inspectable: bool, pending: int|null, oldest_pending_at: string|null, failed: int|null, last_failure: array{at: string, job: string, error: string}|null}
     */
    private function queue(CarbonImmutable $now): array
    {
        $driver = config()->string('queue.default');
        $inspectable = config()->string("queue.connections.{$driver}.driver") === 'database';

        if (! $inspectable) {
            return ['driver' => $driver, 'inspectable' => false, 'pending' => null, 'oldest_pending_at' => null, 'failed' => null, 'last_failure' => null];
        }

        $jobs = DB::table(config()->string("queue.connections.{$driver}.table", 'jobs'));
        $oldest = (clone $jobs)->whereNull('reserved_at')->min('created_at');
        $failed = DB::table(config()->string('queue.failed.table', 'failed_jobs'));
        $last = (clone $failed)->latest('failed_at')->first(['payload', 'exception', 'failed_at']);
        $payload = $last !== null ? json_decode((string) $last->payload, true) : null;

        return [
            'driver' => $driver,
            'inspectable' => true,
            'pending' => (clone $jobs)->count(),
            'oldest_pending_at' => $oldest !== null ? CarbonImmutable::createFromTimestamp((int) $oldest)->toIso8601String() : null,
            'failed' => $failed->count(),
            'last_failure' => $last === null ? null : [
                'at' => CarbonImmutable::parse((string) $last->failed_at)->toIso8601String(),
                'job' => class_basename(is_array($payload) && is_string($payload['displayName'] ?? null) ? $payload['displayName'] : 'Job'),
                'error' => Str::limit(Str::before((string) $last->exception, "\n"), 300),
            ],
        ];
    }

    /**
     * The configured provider, and runs and spend over the last thirty days by kind.
     *
     * @return array{provider: string, model: string, key_set: bool, web_search: bool, auto_verify: bool, cooldown_hours: int, deep_dive_cooldown_hours: int, runs: list<array{kind: string, label: string, total: int, running: int, failed: int, cost_usd: float, tokens: int, web_searches: int}>}
     */
    private function ai(CarbonImmutable $now): array
    {
        $provider = config()->string('analysis.provider');
        $xai = in_array($provider, ['xai', 'grok'], true);
        $since = $now->subDays(self::USAGE_DAYS);

        return [
            'provider' => $xai ? 'xAI Grok' : 'Anthropic Claude',
            'model' => config()->string($xai ? 'services.xai.model' : 'services.anthropic.model'),
            'key_set' => filled(config($xai ? 'services.xai.key' : 'services.anthropic.key')),
            'web_search' => $xai ? config()->boolean('services.xai.web_search') : config()->integer('services.anthropic.web_search_max_uses') > 0,
            'auto_verify' => config()->boolean('analysis.verification.auto'),
            'cooldown_hours' => Analysis::cooldownHours(),
            'deep_dive_cooldown_hours' => DeepDive::cooldownHours(),
            'runs' => [
                $this->runs('deep_dives', 'Deep dives', DeepDive::query()->where('created_at', '>=', $since)),
                $this->runs('analyses', 'Vector analyses', Analysis::query()->where('created_at', '>=', $since)),
                $this->runs('verifications', 'Fact checks', Verification::query()->where('created_at', '>=', $since)),
            ],
        ];
    }

    /**
     * Totals for one kind of AI run, added up by the database. Claude doesn't report cost, so its
     * spend shows as zero.
     *
     * @param  Builder<DeepDive>|Builder<Analysis>|Builder<Verification>  $runs
     * @return array{kind: string, label: string, total: int, running: int, failed: int, cost_usd: float, tokens: int, web_searches: int}
     */
    private function runs(string $kind, string $label, Builder $runs): array
    {
        $byStatus = (clone $runs)->toBase()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
        $count = fn (AnalysisStatus ...$statuses): int => (int) array_sum(array_map(fn (AnalysisStatus $status): int => (int) $byStatus->get($status->value, 0), $statuses));
        $sum = fn (string $key): float => (float) (clone $runs)->sum("usage->{$key}");

        return [
            'kind' => $kind,
            'label' => $label,
            'total' => (int) $byStatus->sum(),
            'running' => $count(AnalysisStatus::Queued, AnalysisStatus::Running),
            'failed' => $count(AnalysisStatus::Failed),
            'cost_usd' => round($sum('cost_usd'), 2),
            'tokens' => (int) ($sum('input_tokens') + $sum('output_tokens')),
            'web_searches' => (int) $sum('web_searches'),
        ];
    }

    /**
     * The latest failed AI runs and county screenings, newest first.
     *
     * @return list<array{kind: string, id: int, subject: string|null, subject_id: int|null, error: string|null, at: string|null}>
     */
    private function failures(): array
    {
        $failed = fn ($query) => $query->where('status', AnalysisStatus::Failed)->latest('id')->limit(self::FAILURES_SHOWN);

        $rows = [
            ...$failed(DeepDive::query()->with('business:id,name'))->get()->map(fn (DeepDive $run): array => [
                'kind' => 'deep_dive', 'id' => $run->id, 'subject' => $run->business?->name, 'subject_id' => $run->business_id, 'error' => $run->error, 'at' => $run->completed_at?->toIso8601String(),
            ]),
            ...$failed(Analysis::query()->with(['target:id,name', 'vector:id,title']))->get()->map(fn (Analysis $run): array => [
                'kind' => 'analysis', 'id' => $run->id, 'subject' => $run->vector->title.' at '.$run->target->name, 'subject_id' => $run->id, 'error' => $run->error, 'at' => $run->completed_at?->toIso8601String(),
            ]),
            ...$failed(Verification::query()->with('finding:id,title'))->get()->map(fn (Verification $run): array => [
                'kind' => 'verification', 'id' => $run->id, 'subject' => $run->finding?->title, 'subject_id' => $run->finding_id, 'error' => $run->error, 'at' => $run->completed_at?->toIso8601String(),
            ]),
            ...$failed(ScreeningRun::query())->get()->map(fn (ScreeningRun $run): array => [
                'kind' => 'screening', 'id' => $run->id, 'subject' => "{$run->county_name} County, {$run->state->value}", 'subject_id' => null, 'error' => $run->error, 'at' => $run->finished_at?->toIso8601String(),
            ]),
        ];

        usort($rows, fn (array $a, array $b): int => strcmp((string) $b['at'], (string) $a['at']));

        return array_slice($rows, 0, self::FAILURES_SHOWN);
    }
}
