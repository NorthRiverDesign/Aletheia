<?php

use App\Services\Businesses\Cents;
use App\Services\Businesses\RecordKeys;

test('business names match across punctuation, case and legal-form words', function (string $a, string $b) {
    expect(RecordKeys::name($a))->toBe(RecordKeys::name($b));
})->with([
    'periods and commas' => ['General Dynamics Land Systems, Inc.', 'GENERAL DYNAMICS LAND SYSTEMS INC'],
    'LLC spelled with dots' => ['Acme Tooling L.L.C.', 'ACME TOOLING LLC'],
    'ampersand' => ['Smith & Sons Co', 'SMITH AND SONS'],
    'leading article' => ['The Macomb Group', 'MACOMB GROUP INC'],
]);

test('a name made only of a legal-form word keeps it', function () {
    expect(RecordKeys::name('Inc.'))->toBe('INC');
});

test('addresses match across street-type spellings and unit markers, but not across suites', function () {
    $key = RecordKeys::address('38500 Mound Road, Suite 200', '48310-3260');

    expect(RecordKeys::address('38500 MOUND RD STE 200', '48310'))->toBe($key)
        ->and(RecordKeys::address('38500 Mound Rd. #200', '48310'))->toBe($key)
        ->and(RecordKeys::address('38500 Mound Rd Ste 300', '48310'))->not->toBe($key)
        ->and(RecordKeys::address('38500 Mound Rd Ste 200', '48311'))->not->toBe($key);
});

test('dollar amounts become whole cents without floating point', function (string $amount, ?int $cents) {
    expect(Cents::parse($amount))->toBe($cents);
})->with([
    ['20833.33', 2_083_333],
    ['150000', 15_000_000],
    ['1,234.5', 123_450],
    ['0.07', 7],
    ['-12.10', -1_210],
    ['', null],
    ['n/a', null],
]);
