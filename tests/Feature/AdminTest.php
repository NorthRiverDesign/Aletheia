<?php

use App\Enums\AnalysisStatus;
use App\Models\Business;
use App\Models\BusinessLink;
use App\Models\DeepDive;
use App\Models\ScreenedArea;
use App\Models\ScreeningRun;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('only admins see the administration overview', function () {
    $this->actingAs(User::factory()->create())->get(route('admin'))->assertForbidden();
    $this->actingAs(User::factory()->contributor()->create())->get(route('admin'))->assertForbidden();
});

test('the overview totals AI spend, lists failures and counts what waits for review', function () {
    $business = Business::factory()->create(['name' => 'NORTHSIDE LOGISTICS']);
    DeepDive::factory()->for($business)->create(['usage' => ['input_tokens' => 1000, 'output_tokens' => 500, 'web_searches' => 3, 'cost_usd' => 0.42]]);
    DeepDive::factory()->for($business)->create(['usage' => ['input_tokens' => 10, 'output_tokens' => 5, 'cost_usd' => 0.08]]);
    DeepDive::factory()->for($business)->create(['status' => AnalysisStatus::Failed, 'error' => 'xAI rejected the credentials.', 'usage' => null]);
    // Older than the window, so it doesn't count.
    DeepDive::factory()->for($business)->create(['usage' => ['cost_usd' => 9.99], 'created_at' => now()->subDays(45)]);
    BusinessLink::factory()->for($business)->count(2)->create();
    ScreeningRun::factory()->create(['status' => AnalysisStatus::Failed, 'error' => 'SBA is down.', 'finished_at' => now()->subHour()]);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Overview')
            ->where('ai.runs.0.kind', 'deep_dives')
            ->where('ai.runs.0.total', 3)
            ->where('ai.runs.0.failed', 1)
            ->where('ai.runs.0.cost_usd', 0.5)
            ->where('ai.runs.0.tokens', 1515)
            ->where('ai.runs.0.web_searches', 3)
            ->where('failures.0.kind', 'deep_dive')
            ->where('failures.0.subject', 'NORTHSIDE LOGISTICS')
            ->where('failures.0.error', 'xAI rejected the credentials.')
            ->where('failures.1.kind', 'screening')
            ->where('failures.1.subject', 'Macomb County, MI')
            ->where('backlog.unverified_links', 2)
            ->where('queue.inspectable', false));
});

test('the data sources page shows what each dataset contributed and which counties are screened', function () {
    ScreenedArea::factory()->create(['businesses_checked' => 13357, 'flagged' => 181]);
    Business::factory()->count(2)->create();

    $this->actingAs(User::factory()->create())
        ->get(route('reference-sources.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('references/Index')
            ->where('datasets.0.key', 'ppp')
            ->where('datasets.0.stats.1.value', 13357)
            ->where('datasets.0.stats.2.value', 2)
            ->where('areas.0.key', 'MI|099')
            ->where('areas.0.flagged', 181)
            ->where('areas.1.screened_at', null)
            ->where('can.screen', false));
});
