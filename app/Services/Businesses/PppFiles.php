<?php

declare(strict_types=1);

namespace App\Services\Businesses;

/**
 * Which of SBA's PPP files hold a state's loans. The smaller-loan files are split by state code,
 * so a state needs only the one or two whose range covers it, plus the file of larger loans. Pure.
 */
final class PppFiles
{
    /**
     * @param  array<string, array{0: string, 1: string}|null>  $files  Each file's URL and the first and last state code it holds, or null for every state.
     * @return list<string>
     */
    public static function forState(string $state, array $files): array
    {
        $chosen = [];

        foreach ($files as $url => $range) {
            if ($range === null || ($state >= $range[0] && $state <= $range[1])) {
                $chosen[] = (string) $url;
            }
        }

        return $chosen;
    }
}
