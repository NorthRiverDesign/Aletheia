<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How a business came into Aletheia. Only screened ones are replaced when their county is screened again.
 */
enum BusinessOrigin: string
{
    use HasOptions;

    case Screening = 'screening';
    case Member = 'member';
    case Research = 'research';

    public function label(): string
    {
        return match ($this) {
            self::Screening => 'Flagged by screening',
            self::Member => 'Added by a member',
            self::Research => 'Found by AI research',
        };
    }
}
