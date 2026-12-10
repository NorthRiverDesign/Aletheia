<?php

declare(strict_types=1);

namespace App\Services\Businesses;

use App\Enums\BusinessOrigin;
use App\Enums\UsState;
use App\Models\Business;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

/**
 * Adds a business someone wants looked at, by hand or from research. The same name at the same
 * address is the business already held, never a second copy.
 */
class BusinessIntake
{
    private CensusGeocoder $geocoder;

    public function __construct(CensusGeocoder $geocoder)
    {
        $this->geocoder = $geocoder;
    }

    /**
     * @param  array{name: string, address: string, city: string|null, state: UsState, zip5: string|null, notes: string|null}  $fields
     * @return array{business: Business, created: bool}
     */
    public function add(array $fields, BusinessOrigin $origin, User $adder): array
    {
        $nameKey = RecordKeys::name($fields['name']);
        $addressKey = RecordKeys::address($fields['address'], $fields['zip5']);

        $existing = Business::query()->where('name_key', $nameKey)->where('address_key', $addressKey)->first();

        if ($existing !== null) {
            return ['business' => $existing, 'created' => false];
        }

        $point = $this->locate($fields);

        $business = Business::create([
            'name' => $fields['name'],
            'origin' => $origin,
            'name_key' => $nameKey,
            'address' => $fields['address'],
            'city' => $fields['city'],
            'state' => $fields['state'],
            'zip5' => $fields['zip5'],
            'address_key' => $addressKey,
            'latitude' => $point['latitude'] ?? null,
            'longitude' => $point['longitude'] ?? null,
            'records' => ['ppp' => [], 'federal' => []],
            'flags' => [],
            'flag_count' => 0,
            'notes' => $fields['notes'],
            'added_by' => $adder->id,
        ]);

        return ['business' => $business, 'created' => true];
    }

    /**
     * A map point for the address. When the geocoder is down the business is still added, without
     * a pin, since the record matters more than its place on the map.
     *
     * @param  array{address: string, city: string|null, state: UsState, zip5: string|null}  $fields
     * @return array{latitude: float, longitude: float}|null
     */
    private function locate(array $fields): ?array
    {
        try {
            return $this->geocoder->one($fields['address'], $fields['city'], $fields['state']->value, $fields['zip5'], config()->string('businesses.geocoder_address_url'));
        } catch (ConnectionException|RequestException $exception) {
            report($exception);

            return null;
        }
    }
}
