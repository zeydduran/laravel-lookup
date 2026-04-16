<?php

declare(strict_types=1);

namespace Zyd\Lookup\Support;

use Illuminate\Http\Request;
use Zyd\Lookup\DTOs\LookupRequestData;

class LookupRequestParser
{
    public function __construct(
        private readonly int $defaultPerPage,
        private readonly int $maxPerPage,
    ) {}

    public function parse(Request $request): LookupRequestData
    {
        $q = trim((string) $request->query('q', ''));

        $page = max(1, (int) $request->query('page', 1));

        $requestedPerPage = (int) $request->query('per_page', $this->defaultPerPage);
        if ($requestedPerPage < 1) {
            $requestedPerPage = $this->defaultPerPage;
        }

        $perPage = min($requestedPerPage, $this->maxPerPage);

        /** @var array<int, string|int> $selected */
        $selected = array_values(array_filter(
            array_map($this->normalizeScalar(...), (array) $request->query('selected', [])),
            static fn (string|int|null $v): bool => $v !== null,
        ));

        /** @var array<int, string|int> $exclude */
        $exclude = array_values(array_filter(
            array_map($this->normalizeScalar(...), (array) $request->query('exclude', [])),
            static fn (string|int|null $v): bool => $v !== null,
        ));

        /** @var array<string, mixed> $filters */
        $filters = $this->parseFilters($request->query('filters', []));

        return new LookupRequestData(
            query: $q,
            page: $page,
            perPage: $perPage,
            selected: $selected,
            exclude: $exclude,
            filters: $filters,
        );
    }

    private function normalizeScalar(mixed $value): string|int|null
    {
        if ($value === null || $value === '' || is_bool($value)) {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return (int) $value;
        }

        if (is_string($value)) {
            if (preg_match('/^-?\d+$/', $value) === 1) {
                return (int) $value;
            }

            return $value;
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseFilters(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $out = [];

        foreach ($raw as $key => $value) {
            if (! is_string($key) || $key === '') {
                continue;
            }

            if (is_array($value)) {
                continue;
            }

            $out[$key] = $value;
        }

        return $out;
    }
}
