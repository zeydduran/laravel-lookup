<?php

declare(strict_types=1);

namespace Zyd\Lookup\Tests\Integration;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;
use Zyd\Lookup\Builders\LookupBuilder;
use Zyd\Lookup\Support\LookupResponseFactory;
use Zyd\Lookup\Tests\Fixtures\LookupItem;

final class LookupBuilderTest extends TestCase
{
    private static Capsule $capsule;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $capsule = new Capsule;
        $capsule->addConnection([
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        $capsule->setAsGlobal();
        $capsule->bootEloquent();

        $schema = $capsule->getConnection()->getSchemaBuilder();
        $schema->create('lookup_items', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('tax_number')->nullable();
            $table->unsignedBigInteger('company_id')->nullable();
        });

        self::$capsule = $capsule;
    }

    public static function tearDownAfterClass(): void
    {
        self::$capsule->getConnection()->getSchemaBuilder()->dropIfExists('lookup_items');
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();

        LookupItem::query()->delete();

        LookupItem::query()->insert([
            ['id' => 1, 'name' => 'Acme A.Ş.', 'tax_number' => '111', 'company_id' => 10],
            ['id' => 2, 'name' => 'Beto Ltd.', 'tax_number' => '222', 'company_id' => 10],
            ['id' => 3, 'name' => 'Gamma', 'tax_number' => '333', 'company_id' => 20],
            ['id' => 4, 'name' => 'Acme Branch', 'tax_number' => '444', 'company_id' => 20],
        ]);
    }

    private function makeBuilder(): LookupBuilder
    {
        return new LookupBuilder(LookupItem::query(), new LookupResponseFactory, true);
    }

    public function test_search_mode_filters_like_and_paginates(): void
    {
        $response = $this->makeBuilder()
            ->searchable(['name', 'tax_number'])
            ->value('id')
            ->label('name')
            ->defaultPerPage(2)
            ->applyRequest(Request::create('/lookup', 'GET', [
                'q' => 'acme',
                'page' => 1,
                'per_page' => 2,
            ]))
            ->response();

        $payload = $response->getData(true);

        $this->assertCount(2, $payload['data']);
        $this->assertSame(1, $payload['data'][0]['value']);
        $this->assertSame('Acme A.Ş.', $payload['data'][0]['label']);
        $this->assertSame(1, $payload['pagination']['page']);
        $this->assertSame(2, $payload['pagination']['per_page']);
        $this->assertFalse($payload['pagination']['has_more']);
        $this->assertSame(2, $payload['pagination']['total']);
    }

    public function test_exclude_removes_rows_from_search(): void
    {
        $response = $this->makeBuilder()
            ->searchable(['name'])
            ->value('id')
            ->label('name')
            ->excludeUsing('id')
            ->applyRequest(Request::create('/lookup', 'GET', [
                'q' => 'a',
                'exclude' => [1],
                'per_page' => 20,
            ]))
            ->response();

        $payload = $response->getData(true);
        $ids = array_column($payload['data'], 'value');

        $this->assertNotContains(1, $ids);
    }

    public function test_custom_filter_applies(): void
    {
        $response = $this->makeBuilder()
            ->searchable(['name'])
            ->value('id')
            ->label('name')
            ->filter('company_id', function ($query, mixed $value): void {
                $query->where('company_id', (int) $value);
            })
            ->applyRequest(Request::create('/lookup', 'GET', [
                'filters' => ['company_id' => '20'],
                'per_page' => 20,
            ]))
            ->response();

        $payload = $response->getData(true);
        $this->assertCount(2, $payload['data']);
        $this->assertSame([3, 4], array_column($payload['data'], 'value'));
    }

    public function test_resolve_mode_preserves_selected_order_and_paginates_ids(): void
    {
        $response = $this->makeBuilder()
            ->value('id')
            ->label('name')
            ->defaultPerPage(2)
            ->applyRequest(Request::create('/lookup', 'GET', [
                'selected' => [3, 1, 4],
                'page' => 2,
                'per_page' => 2,
            ]))
            ->response();

        $payload = $response->getData(true);

        $this->assertCount(1, $payload['data']);
        $this->assertSame(4, $payload['data'][0]['value']);
        $this->assertSame('Acme Branch', $payload['data'][0]['label']);
        $this->assertSame(3, $payload['pagination']['total']);
        $this->assertFalse($payload['pagination']['has_more']);
    }

    public function test_unknown_filter_throws_when_not_ignored(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $builder = new LookupBuilder(LookupItem::query(), new LookupResponseFactory, false);

        $builder
            ->value('id')
            ->label('name')
            ->applyRequest(Request::create('/lookup', 'GET', [
                'filters' => ['missing' => '1'],
            ]))
            ->response();
    }

    public function test_meta_closure_is_applied(): void
    {
        $response = $this->makeBuilder()
            ->value('id')
            ->label('name')
            ->meta(fn (LookupItem $item): array => ['tax' => $item->tax_number])
            ->applyRequest(Request::create('/lookup', 'GET', [
                'selected' => [1],
            ]))
            ->response();

        $payload = $response->getData(true);

        $this->assertSame('111', $payload['data'][0]['meta']['tax']);
    }

    public function test_page_one_merges_selected_before_search_hits(): void
    {
        $response = $this->makeBuilder()
            ->searchable(['name'])
            ->value('id')
            ->label('name')
            ->applyRequest(Request::create('/lookup', 'GET', [
                'q' => 'a',
                'selected' => [2, 3],
                'page' => 1,
                'per_page' => 5,
            ]))
            ->response();

        $payload = $response->getData(true);
        $values = array_column($payload['data'], 'value');

        $this->assertSame([2, 3, 1, 4], $values);
        $this->assertSame(2, $payload['pagination']['total']);
        $this->assertFalse($payload['pagination']['has_more']);
    }

    public function test_page_two_search_hides_selected_ids(): void
    {
        $response = $this->makeBuilder()
            ->searchable(['name'])
            ->value('id')
            ->label('name')
            ->defaultPerPage(1)
            ->applyRequest(Request::create('/lookup', 'GET', [
                'q' => 'a',
                'selected' => [1],
                'page' => 2,
                'per_page' => 1,
            ]))
            ->response();

        $payload = $response->getData(true);

        $this->assertSame(2, $payload['pagination']['page'], 'paginator sayfa numarası istekle eşleşmeli');
        $this->assertSame(2, $payload['pagination']['total']);
        $this->assertCount(1, $payload['data']);
        $this->assertNotSame(1, $payload['data'][0]['value']);
        $this->assertSame(4, $payload['data'][0]['value']);
    }
}
