<?php

use App\Services\Businesses\RecordKeys;
use App\Services\Businesses\ScreeningRules;

function candidate(string $name, string $street, array $ppp = [], array $federal = []): array
{
    return [
        'name' => $name,
        'name_key' => RecordKeys::name($name),
        'address' => $street,
        'city' => 'WARREN',
        'zip5' => '48093',
        'address_key' => RecordKeys::address($street, '48093'),
        'ppp' => $ppp,
        'federal' => $federal,
    ];
}

function loan(int $amountCents, ?int $jobs, string $draw = 'first', ?string $naics = '541110', string $number = '1'): array
{
    return [
        'loan' => $number,
        'draw' => $draw,
        'amount_cents' => $amountCents,
        'jobs' => $jobs,
        'approved' => '2021-02-01',
        'lender' => 'Example Bank',
        'forgiven_cents' => null,
        'naics' => $naics,
    ];
}

function award(string $kind = 'contracts'): array
{
    return ['recipient_id' => fake()->uuid().'-C', 'uei' => null, 'kind' => $kind, 'amount_cents' => 100_000_00];
}

function rulesFor(array $candidates): array
{
    return array_map(fn (array $flags) => array_column($flags, 'rule'), ScreeningRules::screen($candidates));
}

test('a loan is flagged only when it is above the payroll cap per job', function (int $amountCents, int $jobs, bool $flagged) {
    $flags = ScreeningRules::screen(['a' => candidate('Alpha LLC', '1 Main St', [loan($amountCents, $jobs)])]);

    expect(isset($flags['a']))->toBe($flagged);
})->with([
    'exactly at the cap' => [3_125_000, 1, false],
    'a cent over the cap' => [3_125_001, 1, true],
    'over the cap per job across two jobs' => [6_250_200, 2, true],
    'within the cap across two jobs' => [6_250_000, 2, false],
]);

test('restaurant and hotel second draws get the larger 3.5-month cap', function () {
    $hotel = loan(4_000_000, 1, draw: 'second', naics: '721110');
    $hotelFirstDraw = loan(4_000_000, 1, draw: 'first', naics: '721110');

    expect(rulesFor(['a' => candidate('Inn LLC', '1 Main St', [$hotel])]))->toBe([])
        ->and(rulesFor(['a' => candidate('Inn LLC', '1 Main St', [$hotelFirstDraw])]))->toBe(['a' => ['ppp_over_payroll_cap']])
        ->and(rulesFor(['a' => candidate('Inn LLC', '1 Main St', [loan(4_375_001, 1, draw: 'second', naics: '722511')])]))->toBe(['a' => ['ppp_over_payroll_cap']]);
});

test('a loan without reported jobs is not judged by the payroll cap', function () {
    expect(rulesFor(['a' => candidate('Alpha LLC', '1 Main St', [loan(15_000_000, null), loan(15_000_000, 0, 'second', number: '2')])]))->toBe([]);
});

test('two loans of the same draw are flagged, a first and a second draw are not', function () {
    $twoFirsts = [loan(100_000, 5, number: '1'), loan(100_000, 5, number: '2')];
    $firstAndSecond = [loan(100_000, 5, number: '1'), loan(100_000, 5, 'second', number: '2')];

    $flags = ScreeningRules::screen(['a' => candidate('Alpha LLC', '1 Main St', $twoFirsts)]);

    expect($flags['a'][0])->toBe(['rule' => 'ppp_repeat_draw', 'draws' => ['first' => ['1', '2']]])
        ->and(rulesFor(['a' => candidate('Alpha LLC', '1 Main St', $firstAndSecond)]))->toBe([]);
});

test('six differently named borrowers at one address are flagged; five are not', function () {
    $small = loan(100_000, 5);
    $five = [
        'a' => candidate('Alpha LLC', '1 Main St Ste 5', [$small]),
        'b' => candidate('Beta Inc', '1 Main Street Suite 5', [$small]),
        'c' => candidate('Gamma Corp', '1 MAIN ST #5', [$small]),
        'd' => candidate('Delta LLC', '1 Main St Ste 5', [$small]),
        'e' => candidate('Epsilon LLC', '1 Main St Ste 5', [$small]),
    ];
    $six = [...$five, 'f' => candidate('Zeta LLC', '1 Main St Ste 5', [$small])];

    expect(rulesFor($five))->toBe([])
        ->and(array_keys(rulesFor($six)))->toBe(['a', 'b', 'c', 'd', 'e', 'f'])
        ->and(ScreeningRules::screen($six)['a'][0])->toBe([
            'rule' => 'shared_borrower_address',
            'count' => 6,
            'others' => ['Beta Inc', 'Delta LLC', 'Epsilon LLC', 'Gamma Corp', 'Zeta LLC'],
        ]);
});

test('records without a street are never grouped by address', function () {
    $small = loan(100_000, 5);

    expect(rulesFor([
        'a' => candidate('Alpha LLC', '', [$small]),
        'b' => candidate('Beta Inc', '', [$small]),
        'c' => candidate('Gamma Corp', '', [$small]),
    ]))->toBe([]);
});

test('two federal recipients at one address are flagged, but one recipient counted twice is not', function () {
    expect(rulesFor([
        'a' => candidate('Alpha LLC', '9 Industrial Dr', federal: [award('contracts'), award('grants')]),
    ]))->toBe([])
        ->and(rulesFor([
            'a' => candidate('Alpha LLC', '9 Industrial Dr', federal: [award()]),
            'b' => candidate('Alpha Holdings LLC', '9 Industrial Drive', federal: [award()]),
        ]))->toBe(['a' => ['shared_contractor_address'], 'b' => ['shared_contractor_address']]);
});
