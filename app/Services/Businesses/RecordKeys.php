<?php

declare(strict_types=1);

namespace App\Services\Businesses;

/**
 * Comparison keys for business names and street addresses, so records from different datasets
 * (and different spellings within one) line up. Pure: no I/O, no state.
 */
final class RecordKeys
{
    /** Legal-form words that differ between filings of the same business. */
    private const NAME_SUFFIXES = ['LLC', 'INC', 'INCORPORATED', 'CORP', 'CORPORATION', 'CO', 'COMPANY', 'LTD', 'LIMITED', 'PC', 'PLLC', 'LLP', 'LP'];

    /** Unit words all become "#", so "Suite 200", "Ste. 200" and "#200" match. */
    private const UNIT_WORDS = ['SUITE', 'STE', 'UNIT', 'APT', 'APARTMENT', 'RM', 'ROOM'];

    private const STREET_WORDS = [
        'STREET' => 'ST', 'AVENUE' => 'AVE', 'ROAD' => 'RD', 'DRIVE' => 'DR', 'BOULEVARD' => 'BLVD',
        'LANE' => 'LN', 'COURT' => 'CT', 'HIGHWAY' => 'HWY', 'PARKWAY' => 'PKWY', 'CIRCLE' => 'CIR',
        'PLACE' => 'PL', 'TERRACE' => 'TER', 'TRAIL' => 'TRL', 'NORTH' => 'N', 'SOUTH' => 'S',
        'EAST' => 'E', 'WEST' => 'W', 'BUILDING' => 'BLDG', 'FLOOR' => 'FL',
    ];

    public static function name(string $name): string
    {
        $words = self::words(str_replace('&', ' AND ', $name));

        if (($words[0] ?? null) === 'THE' && count($words) > 1) {
            array_shift($words);
        }

        while (count($words) > 1 && in_array(end($words), self::NAME_SUFFIXES, true)) {
            array_pop($words);
        }

        return implode(' ', $words);
    }

    public static function address(string $street, ?string $zip5): string
    {
        $words = array_map(
            fn (string $word): string => in_array($word, self::UNIT_WORDS, true) ? '#' : (self::STREET_WORDS[$word] ?? $word),
            self::words(str_replace('#', ' # ', $street)),
        );

        return implode(' ', $words).'|'.substr((string) $zip5, 0, 5);
    }

    /**
     * A county name as PPP spells it ("SAINT CLAIR") and as the Census does ("St. Clair") alike.
     */
    public static function county(string $name): string
    {
        $words = array_map(
            fn (string $word): string => match ($word) {
                'ST' => 'SAINT',
                'STE' => 'SAINTE',
                default => $word,
            },
            self::words($name),
        );

        return implode(' ', $words);
    }

    /**
     * Upper-case words with punctuation removed. Dots and apostrophes join ("L.L.C." is "LLC").
     *
     * @return list<string>
     */
    private static function words(string $value): array
    {
        $value = mb_strtoupper(str_replace(['.', "'", '’'], '', $value));
        $value = (string) preg_replace('/[^\p{L}\p{N}#]+/u', ' ', $value);

        return array_values(array_filter(explode(' ', $value), fn (string $word): bool => $word !== ''));
    }
}
