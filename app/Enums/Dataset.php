<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Public datasets Aletheia reads into its own records, as opposed to research links it only hands
 * to the AI as starting points.
 */
enum Dataset: string
{
    case Ppp = 'ppp';
    case UsaSpending = 'usaspending';
    case Census = 'census';
    case Research = 'research';

    public function label(): string
    {
        return match ($this) {
            self::Ppp => 'Paycheck Protection Program loans',
            self::UsaSpending => 'Federal contracts and grants',
            self::Census => 'Census geocoder and county outlines',
            self::Research => 'AI research',
        };
    }

    public function publisher(): string
    {
        return match ($this) {
            self::Ppp => 'U.S. Small Business Administration',
            self::UsaSpending => 'USAspending.gov, U.S. Treasury',
            self::Census => 'U.S. Census Bureau',
            self::Research => 'Deep dives on '.(config('analysis.provider') === 'anthropic' ? 'Claude' : 'Grok'),
        };
    }

    /**
     * How Aletheia uses the dataset.
     */
    public function use(): string
    {
        return match ($this) {
            self::Ppp => 'Every loan in a county is read and screened for loans above the payroll cap, repeat draws, and many borrowers at one address. Only businesses that match are kept, with their loans.',
            self::UsaSpending => 'Contract and grant recipients in a county are screened with the PPP loans, and each business profile looks up awards to its name live.',
            self::Census => 'Places business addresses on the map and frames each screened county.',
            self::Research => 'Reads state business registries, filings and news for one business, and records the people, organizations and addresses it finds. Unverified until a reviewer checks it.',
        };
    }

    public function url(): ?string
    {
        return match ($this) {
            self::Ppp => 'https://data.sba.gov/dataset/ppp-foia',
            self::UsaSpending => 'https://www.usaspending.gov/',
            self::Census => 'https://geocoding.geo.census.gov/',
            self::Research => null,
        };
    }
}
