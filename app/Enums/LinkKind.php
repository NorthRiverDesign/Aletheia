<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a business is linked to. Links of the same kind and match key connect businesses.
 */
enum LinkKind: string
{
    use HasOptions;

    case Person = 'person';
    case Organization = 'organization';
    case Address = 'address';

    public function label(): string
    {
        return match ($this) {
            self::Person => 'Person',
            self::Organization => 'Organization',
            self::Address => 'Address',
        };
    }
}
