<?php

declare(strict_types=1);

namespace App\Services\Analysis;

use App\Enums\LinkKind;

final readonly class DeepDiveResult
{
    public string $summary;

    public int $riskScore;

    /** @var list<LinkData> */
    public array $links;

    /** @var list<array{title: string, detail: string, url: string|null}> */
    public array $concerns;

    public string $model;

    /** @var array<string, int|float> */
    public array $usage;

    /**
     * @param  list<LinkData>  $links
     * @param  list<array{title: string, detail: string, url: string|null}>  $concerns
     * @param  array<string, int|float>  $usage
     */
    public function __construct(string $summary, int $riskScore, array $links, array $concerns, string $model, array $usage = [])
    {
        $this->summary = $summary;
        $this->riskScore = $riskScore;
        $this->links = $links;
        $this->concerns = $concerns;
        $this->model = $model;
        $this->usage = $usage;
    }

    /**
     * Build a result from the arguments of a `record_deep_dive` tool call, discarding anything malformed.
     *
     * @param  array<mixed>  $input
     * @param  array<string, int|float>  $usage
     */
    public static function fromToolInput(array $input, string $model, array $usage = []): self
    {
        $links = [];

        foreach (['people' => LinkKind::Person, 'organizations' => LinkKind::Organization, 'addresses' => LinkKind::Address] as $key => $kind) {
            foreach (self::list($input[$key] ?? null) as $item) {
                $link = is_array($item) ? LinkData::fromArray($kind, $item) : null;

                // The same entity listed twice keeps its first entry.
                if ($link !== null && ! isset($links[$kind->value.'|'.$link->matchKey])) {
                    $links[$kind->value.'|'.$link->matchKey] = $link;
                }
            }
        }

        $concerns = [];

        foreach (self::list($input['concerns'] ?? null) as $item) {
            $title = is_array($item) && is_string($item['title'] ?? null) ? mb_substr(trim($item['title']), 0, 255) : '';

            if ($title !== '') {
                $concerns[] = [
                    'title' => $title,
                    'detail' => is_string($item['detail'] ?? null) ? trim($item['detail']) : '',
                    'url' => ReferenceLink::webUrl($item['url'] ?? null),
                ];
            }
        }

        $score = $input['risk_score'] ?? 0;

        return new self(
            summary: is_string($input['summary'] ?? null) ? trim($input['summary']) : '',
            riskScore: max(0, min(100, is_numeric($score) ? (int) round((float) $score) : 0)),
            links: array_values($links),
            concerns: $concerns,
            model: $model,
            usage: $usage,
        );
    }

    /**
     * @return list<mixed>
     */
    private static function list(mixed $value): array
    {
        return is_array($value) ? array_values($value) : [];
    }
}
