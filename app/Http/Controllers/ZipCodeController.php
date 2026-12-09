<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\ZipLocator;
use Illuminate\Http\JsonResponse;

class ZipCodeController extends Controller
{
    /**
     * Where a ZIP code is, so the map can center on it.
     */
    public function __invoke(string $zip, ZipLocator $locator): JsonResponse
    {
        $center = $locator->locate($zip);

        abort_if($center === null, 404, "Couldn't find ZIP code {$zip}. Try a nearby one.");

        return response()->json($center);
    }
}
