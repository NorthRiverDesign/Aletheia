<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\AdminOverview;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AdminController extends Controller
{
    /**
     * Whether background work is flowing, what AI runs cost, what failed, and what waits for review.
     */
    public function __invoke(AdminOverview $overview): Response
    {
        Gate::authorize('administer');

        return Inertia::render('admin/Overview', [
            ...$overview->for(CarbonImmutable::now()),
            'usageDays' => AdminOverview::USAGE_DAYS,
        ]);
    }
}
