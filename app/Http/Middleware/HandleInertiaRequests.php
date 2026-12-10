<?php

namespace App\Http\Middleware;

use App\Enums\FindingStatus;
use App\Models\Finding;
use App\Models\Target;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
                // Members vote; contributors and admins may also propose vectors and targets.
                'canPropose' => $request->user()?->can('create', Target::class) ?? false,
            ],
            // The region maps open on, e.g. Metro Detroit.
            'home' => config()->array('map.home'),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // Counts beside sidebar entries, for reviewers only.
            'attention' => fn (): ?array => $request->user()?->can('viewAny', Finding::class)
                ? ['review' => Finding::query()->where('status', FindingStatus::Pending)->count()]
                : null,
        ];
    }
}
