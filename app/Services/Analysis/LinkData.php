<?php

declare(strict_types=1);

namespace App\Services\Analysis;

use App\Enums\LinkKind;
use App\Enums\UsState;
use App\Models\BusinessLink;

/**
 * A person, organization or address that research tied to a business, as the model reported it.
 */
final readonly class LinkData
{
    public LinkKind $kind;

    public string $name;

    public string $matchKey;

    public ?string $role;

    public ?string $detail;

    public ?string $sourceUrl;

    public ?string $street;

    public ?string $city;

    public ?UsState $state;

    public ?string $zip5;

    public function __construct(LinkKind $kind, string $name, string $matchKey, ?string $role, ?string $detail, ?string $sourceUrl, ?string $street = null, ?string $city = null, ?UsState $state = null, ?string $zip5 = null)
    {
        $this->kind = $kind;
        $this->name = $name;
        $this->matchKey = $matchKey;
        $this->role = $role;
        $this->detail = $detail;
        $this->sourceUrl = $sourceUrl;
        $this->street = $street;
        $this->city = $city;
        $this->state = $state;
        $this->zip5 = $zip5;
    }

    /**
     * Build a link from model output, discarding anything unnamed or unsourced.
     *
     * @param  array<mixed>  $input
     */
    public static function fromArray(LinkKind $kind, array $input): ?self
    {
        $sourceUrl = ReferenceLink::webUrl($input['source_url'] ?? null);
        $street = self::text($input['street'] ?? null, 255);
        $city = self::text($input['city'] ?? null, 255);
        $state = UsState::tryFrom(strtoupper(self::text($input['state'] ?? null)));
        $zip5 = preg_match('/^\d{5}/', self::text($input['zip'] ?? null), $zip) === 1 ? $zip[0] : null;

        $name = $kind === LinkKind::Address
            ? trim(implode(', ', array_filter([$street, $city, trim(($state->value ?? '').' '.($zip5 ?? ''))])))
            : self::text($input['name'] ?? null, 255);

        // Longer links don't fit the column, and a cut link leads nowhere.
        if ($sourceUrl === null || strlen($sourceUrl) > 2048 || $name === '' || ($kind === LinkKind::Address && $street === '')) {
            return null;
        }

        $matchKey = BusinessLink::matchKey($kind, $kind === LinkKind::Address ? $street : $name, $zip5);

        if (trim(str_replace('|', '', $matchKey)) === '') {
            return null;
        }

        return new self(
            kind: $kind,
            name: mb_substr($name, 0, 255),
            matchKey: $matchKey,
            role: self::text($input['role'] ?? null, 80) ?: null,
            detail: self::text($input['detail'] ?? null) ?: null,
            sourceUrl: $sourceUrl,
            street: $street ?: null,
            city: $city ?: null,
            state: $state,
            zip5: $zip5,
        );
    }

    private static function text(mixed $value, ?int $limit = null): string
    {
        $text = is_string($value) ? trim($value) : '';

        return $limit === null ? $text : mb_substr($text, 0, $limit);
    }
}
