<?php

use App\Enums\UsState;
use App\Services\Businesses\PppFiles;
use App\Services\Businesses\RecordKeys;

test('a state reads the large-loan file and the small-loan files whose range covers it', function (string $state, array $numbers) {
    $files = ['plus' => null];

    foreach ([['', 'CA'], ['CA', 'CT'], ['CT', 'FL'], ['FL', 'ID'], ['ID', 'KY'], ['KY', 'MI'], ['MI', 'ND'], ['ND', 'NY'], ['NY', 'OR'], ['OR', 'TX'], ['TX', 'VA'], ['VA', 'WY']] as $i => $range) {
        $files['small'.($i + 1)] = $range;
    }

    expect(PppFiles::forState($state, $files))->toBe(['plus', ...array_map(fn (int $number): string => "small{$number}", $numbers)]);
})->with([
    'Michigan' => ['MI', [6, 7]],
    'Alaska' => ['AK', [1]],
    'Wyoming' => ['WY', [12]],
]);

test('county names compare across spellings', function () {
    expect(RecordKeys::county('St. Clair'))->toBe(RecordKeys::county('SAINT CLAIR'))
        ->and(RecordKeys::county('Ste. Genevieve'))->toBe('SAINTE GENEVIEVE')
        ->and(RecordKeys::county('Macomb'))->toBe('MACOMB');
});

test('state FIPS codes round-trip', function () {
    foreach (UsState::cases() as $state) {
        expect(UsState::fromFips($state->fips()))->toBe($state);
    }

    expect(UsState::fromFips('72'))->toBeNull();
});
