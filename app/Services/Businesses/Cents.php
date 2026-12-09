<?php

declare(strict_types=1);

namespace App\Services\Businesses;

/**
 * Dollar amounts from public datasets as whole cents, so money is never compared as a float.
 */
final class Cents
{
    /**
     * "20833.33", "20,833.3" or "150000" as cents; null when empty or not a number.
     */
    public static function parse(string $amount): ?int
    {
        $amount = str_replace([',', '$', ' '], '', trim($amount));

        if (preg_match('/^(-?)(\d*)(?:\.(\d*))?$/', $amount, $parts) !== 1 || ($parts[2] === '' && ($parts[3] ?? '') === '')) {
            return null;
        }

        $cents = (int) $parts[2] * 100 + (int) str_pad(substr($parts[3] ?? '', 0, 2), 2, '0');

        return $parts[1] === '-' ? -$cents : $cents;
    }
}
