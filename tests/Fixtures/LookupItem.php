<?php

declare(strict_types=1);

namespace Zyd\Lookup\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

class LookupItem extends Model
{
    protected $table = 'lookup_items';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'tax_number',
        'company_id',
    ];
}
