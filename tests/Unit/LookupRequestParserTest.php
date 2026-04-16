<?php

declare(strict_types=1);

namespace Zyd\Lookup\Tests\Unit;

use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;
use Zyd\Lookup\Support\LookupRequestParser;

final class LookupRequestParserTest extends TestCase
{
    public function test_it_parses_query_page_per_page_selected_exclude_and_filters(): void
    {
        $parser = new LookupRequestParser(20, 100);

        $request = Request::create(
            'http://localhost.test/lookup',
            'GET',
            [
                'q' => ' acme ',
                'page' => '2',
                'per_page' => '999',
                'selected' => ['15', 'x'],
                'exclude' => ['1'],
                'filters' => [
                    'company_id' => '4',
                    'ignored_array' => ['nested'],
                ],
            ],
        );

        $data = $parser->parse($request);

        $this->assertSame('acme', $data->query);
        $this->assertSame(2, $data->page);
        $this->assertSame(100, $data->perPage);
        $this->assertSame([15, 'x'], $data->selected);
        $this->assertSame([1], $data->exclude);
        $this->assertSame(['company_id' => '4'], $data->filters);
    }
}
