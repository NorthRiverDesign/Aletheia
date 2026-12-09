<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AnalysisStatus;
use App\Models\ScreeningRun;
use App\Services\Businesses\BusinessScreen;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

class ScreenCounty implements ShouldQueue
{
    use Queueable;

    /**
     * A run streams over a gigabyte, so a failed one is left for an admin to start again.
     */
    public int $tries = 1;

    /** The largest Metro Detroit county took 11 minutes; this leaves room for a slow download. */
    public int $timeout = 1800;

    public bool $deleteWhenMissingModels = true;

    /** Seconds between progress writes, so the database isn't written to on every report. */
    private const PROGRESS_INTERVAL = 2;

    public ScreeningRun $run;

    public function __construct(ScreeningRun $run)
    {
        $this->run = $run;
    }

    public function handle(BusinessScreen $screen): void
    {
        $run = $this->run;

        if ($run->status !== AnalysisStatus::Queued) {
            return;
        }

        $run->update(['status' => AnalysisStatus::Running, 'started_at' => now(), 'stage' => 'Starting', 'progress' => null]);

        $reported = 0.0;
        $result = $screen->run($run->area(), progress: function (string $stage, ?int $percent) use ($run, &$reported): void {
            if ($stage === $run->stage && microtime(true) - $reported < self::PROGRESS_INTERVAL) {
                return;
            }

            $reported = microtime(true);
            $run->update(['stage' => $stage, 'progress' => $percent]);
        });

        $run->update([
            'status' => AnalysisStatus::Completed,
            'stage' => null,
            'progress' => 100,
            'result' => $result,
            'finished_at' => now(),
        ]);

        // The county's area row holds what the latest run found; older runs add nothing.
        ScreeningRun::query()
            ->where('state', $run->state)
            ->where('county_fips', $run->county_fips)
            ->whereKeyNot($run->id)
            ->whereNotIn('status', [AnalysisStatus::Queued, AnalysisStatus::Running])
            ->delete();
    }

    /**
     * Unreadable datasets, outages and timeouts all end here, so the run never stays "running".
     */
    public function failed(?Throwable $exception): void
    {
        $this->run->update([
            'status' => AnalysisStatus::Failed,
            'error' => Str::limit($exception?->getMessage() ?? 'The screening job failed.', 2000),
            'finished_at' => now(),
        ]);
    }
}
