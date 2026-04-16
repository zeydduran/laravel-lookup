<?php

declare(strict_types=1);

namespace Zyd\Lookup\DTOs;

final class LookupOptionData
{
    /**
     * @param  array<string, mixed>|null  $meta
     */
    public function __construct(
        public readonly string|int $value,
        public readonly string $label,
        public readonly ?array $meta = null,
    ) {}

    /**
     * @return array{value: string|int, label: string, meta?: array<string, mixed>}
     */
    public function toArray(): array
    {
        $row = [
            'value' => $this->value,
            'label' => $this->label,
        ];

        if ($this->meta !== null && $this->meta !== []) {
            $row['meta'] = $this->meta;
        }

        return $row;
    }
}
