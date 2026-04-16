<?php

declare(strict_types=1);

namespace Zyd\Lookup\DTOs;

final class LookupRequestData
{
    /**
     * @param  array<int, string|int>  $selected
     * @param  array<int, string|int>  $exclude
     * @param  array<string, mixed>  $filters
     */
    public function __construct(
        public readonly string $query,
        public readonly int $page,
        public readonly int $perPage,
        public readonly array $selected,
        public readonly array $exclude,
        public readonly array $filters,
    ) {}
}
