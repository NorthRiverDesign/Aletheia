<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AnalysisStatus;
use App\Enums\UsState;
use App\Http\Resources\ScreeningRunResource;
use App\Jobs\ScreenCounty;
use App\Models\ScreenedArea;
use App\Models\ScreeningRun;
use App\Services\Businesses\CountyLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Screens a county from the app: the one at a point on the map, or one already screened again.
 */
class ScreeningRunController extends Controller
{
    /**
     * Screenings in progress, and recent failures for admins: polled while one runs, so pages
     * know when to fetch what it found.
     */
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'runs' => ScreeningRunResource::collection(ScreeningRun::query()->shownTo($request->user())->get())->resolve($request),
        ]);
    }

    public function store(Request $request, CountyLookup $counties): RedirectResponse
    {
        Gate::authorize('create', ScreeningRun::class);

        $validated = $request->validate([
            'latitude' => ['required_without:state', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['required_with:latitude', 'nullable', 'numeric', 'between:-180,180'],
            'state' => ['required_without:latitude', 'nullable', Rule::enum(UsState::class)],
            'county_fips' => ['required_with:state', 'nullable', 'regex:/^\d{3}$/'],
        ]);

        $county = isset($validated['latitude'])
            ? $counties->at((float) $validated['latitude'], (float) $validated['longitude'], config()->string('businesses.county_outline_url'))
            : $this->screened(UsState::from($validated['state']), $validated['county_fips']);

        if ($county === null) {
            throw ValidationException::withMessages(['latitude' => __("There's no U.S. county there.")]);
        }

        $active = ScreeningRun::query()
            ->inProgress()
            ->where('state', $county['state'])
            ->where('county_fips', $county['county_fips'])
            ->first();

        if ($active !== null) {
            Inertia::flash('toast', ['type' => 'info', 'message' => __(':county County is already being screened.', ['county' => $active->county_name])]);

            return back();
        }

        $run = ScreeningRun::create([
            'state' => $county['state'],
            'county_fips' => $county['county_fips'],
            'county_name' => $county['name'],
            'status' => AnalysisStatus::Queued,
            'requested_by' => $request->user()->id,
        ]);

        ScreenCounty::dispatch($run);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Screening :county County, :state. It takes a few minutes; flagged businesses appear on the map when it finishes.', ['county' => $run->county_name, 'state' => $run->state->value])]);

        return back();
    }

    /**
     * A county screened before, by its codes, so it can be screened again.
     *
     * @return array{name: string, state: string, county_fips: string}|null
     */
    private function screened(UsState $state, string $countyFips): ?array
    {
        $area = ScreenedArea::query()->where('state', $state)->where('county_fips', $countyFips)->first();

        return $area === null ? null : ['name' => $area->name, 'state' => $state->value, 'county_fips' => $countyFips];
    }
}
