<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\MapAreaRequest;
use App\Http\Resources\BusinessResource;
use App\Http\Resources\ScreeningRunResource;
use App\Models\Business;
use App\Models\ScreenedArea;
use App\Models\ScreeningRun;
use Illuminate\Http\JsonResponse;

class BusinessMapController extends Controller
{
    /** Pins sent for one view. Only businesses worth a look are stored, so this is rarely reached. */
    private const LIMIT = 1000;

    /**
     * Flagged businesses in view, plus ones members added or research found, most flags first, and
     * whether the view has been screened at all, so "nothing flagged here" isn't mistaken for
     * "never checked".
     */
    public function __invoke(MapAreaRequest $request): JsonResponse
    {
        [$south, $west, $north, $east] = array_map('floatval', [
            $request->validated('south'), $request->validated('west'), $request->validated('north'), $request->validated('east'),
        ]);

        $businesses = Business::query()
            ->onMap()
            ->whereBetween('latitude', [$south, $north])
            ->whereBetween('longitude', [$west, $east])
            ->withVoteFrom($request->user())
            ->orderByDesc('flag_count')
            ->orderByDesc('votes_count')
            ->orderBy('id')
            ->limit(self::LIMIT + 1)
            ->get();

        $areas = ScreenedArea::query()->overlapping($south, $west, $north, $east)->orderBy('name')->get();

        return response()->json([
            'businesses' => BusinessResource::collection($businesses->take(self::LIMIT))->resolve($request),
            'truncated' => $businesses->count() > self::LIMIT,
            'covered' => $areas->isNotEmpty(),
            'areas' => $areas->map(fn (ScreenedArea $area): array => [
                'name' => $area->name,
                'state' => $area->state->value,
                'businesses_checked' => $area->businesses_checked,
                'flagged' => $area->flagged,
                'screened_at' => $area->screened_at->toIso8601String(),
            ])->all(),
            // Screenings anywhere, so pins can be expected and the view refreshed when they finish.
            'runs' => ScreeningRunResource::collection(ScreeningRun::query()->shownTo($request->user())->get())->resolve($request),
        ]);
    }
}
