<?php

declare(strict_types=1);

namespace Zyd\Lookup\Facades;

use Illuminate\Support\Facades\Facade;
use Zyd\Lookup\LookupFactory;

/**
 * @method static \Zyd\Lookup\Builders\LookupBuilder for(\Illuminate\Database\Eloquent\Builder $query)
 */
class Lookup extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return LookupFactory::class;
    }
}
