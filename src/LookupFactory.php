<?php

declare(strict_types=1);

namespace Zyd\Lookup;

use Illuminate\Database\Eloquent\Builder;
use Zyd\Lookup\Builders\LookupBuilder;
use Zyd\Lookup\Support\LookupResponseFactory;

class LookupFactory
{
    public function for(Builder $query): LookupBuilder
    {
        $builder = new LookupBuilder(
            $query,
            new LookupResponseFactory,
            (bool) config('lookup.ignore_unknown_filters', true),
        );

        $builder->defaultPerPage((int) config('lookup.default_per_page', 20));
        $builder->maxPerPage((int) config('lookup.max_per_page', 100));

        return $builder;
    }
}
