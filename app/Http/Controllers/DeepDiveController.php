<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\RunDeepDive;
use App\Models\Business;
use App\Models\DeepDive;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Queues AI research into a business.
 */
class DeepDiveController extends Controller
{
    /**
     * Start a deep dive, unless one is running or the last finished within the cooldown.
     */
    public function store(Request $request, Business $business): RedirectResponse
    {
        Gate::authorize('research', $business);

        $blocking = $business->deepDives()->blockingRerun()->latest('id')->first();

        if ($blocking !== null) {
            Inertia::flash('toast', ['type' => 'info', 'message' => $blocking->isInProgress()
                ? __('A deep dive of :name is already running.', ['name' => $business->name])
                : __(':name was researched recently. It can be researched again in :hours hours.', ['name' => $business->name, 'hours' => DeepDive::cooldownHours()])]);

            return to_route('businesses.show', $business);
        }

        RunDeepDive::start($business, $request->user()->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Deep dive queued. Results appear here as they come in.')]);

        // The profile follows the research as it runs, wherever it was started.
        return to_route('businesses.show', $business);
    }
}
