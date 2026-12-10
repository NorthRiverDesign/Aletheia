<?php

declare(strict_types=1);

namespace App\Enums;

enum LinkOrigin: string
{
    use HasOptions;

    case Research = 'research';
    case Member = 'member';

    public function label(): string
    {
        return match ($this) {
            self::Research => 'Found by AI research',
            self::Member => 'Added by a member',
        };
    }
}
