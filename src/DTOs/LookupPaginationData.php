<?php

declare(strict_types=1);

namespace Zyd\Lookup\DTOs;

final class LookupPaginationData
{
    public function __construct(
        public readonly int $page,
        public readonly int $perPage,
        public readonly bool $hasMore,
        public readonly ?int $total = null,
    ) {}

    /**
     * @return array{page: int, per_page: int, has_more: bool, total: int|null}
     */
    public function toArray(): array
    {
        return [
            'page' => $this->page,
            'per_page' => $this->perPage,
            'has_more' => $this->hasMore,
            'total' => $this->total,
        ];
    }
}
