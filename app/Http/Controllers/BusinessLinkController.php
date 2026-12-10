<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\BusinessOrigin;
use App\Enums\LinkKind;
use App\Enums\LinkOrigin;
use App\Enums\UsState;
use App\Http\Requests\StoreBusinessLinkRequest;
use App\Models\Business;
use App\Models\BusinessLink;
use App\Services\Businesses\BusinessIntake;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * The people, organizations and addresses tied to a business: members record them, reviewers
 * confirm or remove what research found, and organizations named can become businesses to track.
 */
class BusinessLinkController extends Controller
{
    /**
     * Record a person, organization or address from a public record. Recording one already there
     * updates it.
     */
    public function store(StoreBusinessLinkRequest $request, Business $business): RedirectResponse
    {
        Gate::authorize('addLink', $business);

        $kind = LinkKind::from($request->string('kind')->toString());
        $street = $request->filled('street') ? trim($request->string('street')->toString()) : null;
        $zip5 = $request->filled('zip5') ? $request->string('zip5')->toString() : null;
        $state = UsState::tryFrom($request->string('state')->toString());
        $name = $kind === LinkKind::Address
            ? implode(', ', array_filter([$street, $request->string('city')->trim()->toString(), trim(($state->value ?? '').' '.($zip5 ?? ''))]))
            : trim($request->string('name')->toString());

        $user = $request->user();
        $matchKey = BusinessLink::matchKey($kind, $kind === LinkKind::Address ? (string) $street : $name, $zip5);
        $existing = $business->links()->where('kind', $kind)->where('match_key', $matchKey)->first();

        // Only reviewers rewrite what a reviewer verified or research found; recording it verifies it.
        if ($existing !== null && $existing->isReviewed() && ! $user->is_admin) {
            Inertia::flash('toast', ['type' => 'info', 'message' => __(':name is already recorded here.', ['name' => $existing->name])]);

            return back();
        }

        $business->links()->updateOrCreate(
            ['kind' => $kind, 'match_key' => $matchKey],
            [
                'name' => $name,
                'role' => $request->filled('role') ? trim($request->string('role')->toString()) : null,
                'street' => $street,
                'city' => $request->filled('city') ? trim($request->string('city')->toString()) : null,
                'state' => $state,
                'zip5' => $zip5,
                'detail' => $request->filled('detail') ? trim($request->string('detail')->toString()) : null,
                'source_url' => $request->string('source_url')->toString(),
                'origin' => LinkOrigin::Member,
                'verified_at' => $user->is_admin ? now() : null,
                'verified_by' => $user->is_admin ? $user->id : null,
            ],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Connection recorded.')]);

        return back();
    }

    /**
     * Confirm what research found against its source, making it visible to members.
     */
    public function verify(Request $request, BusinessLink $link): RedirectResponse
    {
        Gate::authorize('update', $link);

        $link->update(['verified_at' => now(), 'verified_by' => $request->user()->id]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Verified.')]);

        return back();
    }

    /**
     * Remove something wrong or unsupported.
     */
    public function destroy(BusinessLink $link): RedirectResponse
    {
        Gate::authorize('delete', $link);

        $link->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Removed.')]);

        return back();
    }

    /**
     * Track an organization research named as a business of its own, so its pin, research and
     * connections join the rest.
     */
    public function track(Request $request, BusinessLink $link, BusinessIntake $intake): RedirectResponse
    {
        Gate::authorize('track', $link);

        $link->loadMissing('business:id,name,state');

        if ($link->kind !== LinkKind::Organization || $link->street === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Only an organization with a street address can be tracked. Add it as a business instead.')]);

            return back();
        }

        ['business' => $business, 'created' => $created] = $intake->add([
            'name' => $link->name,
            'address' => $link->street,
            'city' => $link->city,
            'state' => $link->state ?? $link->business->state,
            'zip5' => $link->zip5,
            'notes' => __('Named by :business:role.', ['business' => $link->business->name, 'role' => $link->role !== null ? ' as '.$link->role : '']),
        ], BusinessOrigin::Research, $request->user());

        Inertia::flash('toast', ['type' => $created ? 'success' : 'info', 'message' => $created
            ? __('Now tracking :name.', ['name' => $business->name])
            : __(':name is already in Aletheia.', ['name' => $business->name])]);

        return to_route('businesses.show', $business);
    }
}
