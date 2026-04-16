<?php

declare(strict_types=1);

namespace Zyd\Lookup\Support;

use Illuminate\Http\JsonResponse;
use Zyd\Lookup\DTOs\LookupOptionData;
use Zyd\Lookup\DTOs\LookupPaginationData;

class LookupResponseFactory
{
    /**
     * @param  array<int, LookupOptionData>  $options
     */
    public function json(array $options, LookupPaginationData $pagination): JsonResponse
    {
        return new JsonResponse([
            'data' => array_map(static fn (LookupOptionData $o): array => $o->toArray(), $options),
            'pagination' => $pagination->toArray(),
        ]);
    }
}
