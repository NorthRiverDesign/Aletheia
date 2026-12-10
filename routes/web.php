<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AnalysisController;
use App\Http\Controllers\BannedEmailDomainController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\BusinessLinkController;
use App\Http\Controllers\BusinessMapController;
use App\Http\Controllers\DeepDiveController;
use App\Http\Controllers\FindingController;
use App\Http\Controllers\MapController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\ReferenceSourceController;
use App\Http\Controllers\ScreeningRunController;
use App\Http\Controllers\TargetController;
use App\Http\Controllers\VectorController;
use App\Http\Controllers\VerificationController;
use App\Http\Controllers\VoteController;
use App\Http\Controllers\ZipCodeController;
use Illuminate\Support\Facades\Route;

// Signed-in members are sent on to the map by the guest middleware.
Route::inertia('/', 'Welcome')->middleware('guest')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    // The map is the dashboard; the old address still works.
    Route::redirect('dashboard', '/map')->name('dashboard');
    Route::get('map', MapController::class)->name('map');
    // Each new ZIP code is a request to the Census Bureau, so lookups are rationed.
    Route::get('map/zip/{zip}', ZipCodeController::class)
        ->where('zip', '[0-9]{5}')
        ->middleware('throttle:30,1')
        ->name('map.zip');
    Route::get('map/businesses', BusinessMapController::class)->name('map.businesses');
    Route::get('screenings', [ScreeningRunController::class, 'index'])->name('screenings.index');
    // A screening streams over a gigabyte of public data, so starting one is rationed.
    Route::post('screenings', [ScreeningRunController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('screenings.store');

    Route::get('businesses', [BusinessController::class, 'index'])->name('businesses.index');
    // Each new business may be a Census geocoder request, so adding is rationed.
    Route::post('businesses', [BusinessController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('businesses.store');
    Route::get('businesses/{business}', [BusinessController::class, 'show'])->name('businesses.show');
    Route::post('businesses/{business}/deep-dives', [DeepDiveController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('businesses.deep-dives.store');
    Route::post('businesses/{business}/links', [BusinessLinkController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('businesses.links.store');
    Route::patch('business-links/{link}/verify', [BusinessLinkController::class, 'verify'])->name('business-links.verify');
    Route::delete('business-links/{link}', [BusinessLinkController::class, 'destroy'])->name('business-links.destroy');
    Route::post('business-links/{link}/track', [BusinessLinkController::class, 'track'])
        ->middleware('throttle:20,1')
        ->name('business-links.track');
    Route::post('businesses/{business}/vote', [VoteController::class, 'business'])
        ->middleware('throttle:60,1')
        ->name('businesses.vote');
    Route::post('businesses/{business}/investigate', [BusinessController::class, 'investigate'])
        ->middleware('throttle:30,1')
        ->name('businesses.investigate');

    Route::resource('vectors', VectorController::class);
    Route::patch('vectors/{vector}/status', [VectorController::class, 'updateStatus'])->name('vectors.status');
    Route::post('vectors/{vector}/vote', [VoteController::class, 'vector'])
        ->middleware('throttle:60,1')
        ->name('vectors.vote');

    Route::resource('targets', TargetController::class);
    Route::patch('targets/{target}/status', [TargetController::class, 'updateStatus'])->name('targets.status');
    Route::patch('targets/{target}/location', [TargetController::class, 'updateLocation'])->name('targets.location');
    Route::post('targets/{target}/vote', [VoteController::class, 'target'])
        ->middleware('throttle:60,1')
        ->name('targets.vote');

    Route::resource('analyses', AnalysisController::class)->only(['index', 'store', 'show']);
    Route::resource('findings', FindingController::class)->only(['index', 'show', 'update']);
    Route::post('findings/{finding}/verify', [VerificationController::class, 'store'])->name('findings.verify');
    Route::post('analyses/{analysis}/verify', [VerificationController::class, 'analysis'])->name('analyses.verify');

    Route::resource('reference-sources', ReferenceSourceController::class)->only(['index', 'store', 'destroy']);
    Route::patch('reference-sources/{reference_source}/verify', [ReferenceSourceController::class, 'verify'])->name('reference-sources.verify');

    Route::get('admin', AdminController::class)->name('admin');

    Route::get('members', [MemberController::class, 'index'])->name('members.index');
    Route::put('members/{user}/ban', [MemberController::class, 'ban'])->name('members.ban');
    Route::delete('members/{user}/ban', [MemberController::class, 'unban'])->name('members.unban');
    Route::put('members/{user}/contributor', [MemberController::class, 'grantContributor'])->name('members.contributor');
    Route::delete('members/{user}/contributor', [MemberController::class, 'revokeContributor'])->name('members.contributor.revoke');
    Route::resource('banned-domains', BannedEmailDomainController::class)->only(['store', 'destroy']);
});

require __DIR__.'/settings.php';
