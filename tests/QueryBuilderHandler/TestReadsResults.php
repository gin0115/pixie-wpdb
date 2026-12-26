<?php

declare(strict_types=1);

/**
 * Tests for reading single values, large results and pages.
 *
 * @since 1.0.0
 * @author Glynn Quelch <glynn.quelch@gmail.com>
 */

namespace Pixie\Tests\QueryBuilderHandler;

use stdClass;
use Exception;
use Generator;
use WP_UnitTestCase;
use Pixie\QueryBuilder\Raw;
use Pixie\QueryBuilder\Paginator;
use Pixie\Tests\ShopTablesTrait;
use Symfony\Component\VarDumper\VarDumper;

class TestReadsResults extends WP_UnitTestCase
{
    use ShopTablesTrait;

    /** @dataProvider prefixes */
    public function testValue(?string $prefix): void
    {
        $this->prefix = $prefix;
        $this->assertSame('Bob', $this->people()->where('id', 2)->value('name'));
        $this->assertSame('Bob', $this->people()->where('id', 2)->value($this->t('people.name')));
        $this->assertSame('Cat', $this->people()->orderBy('visits', 'DESC')->value('name'));
        $this->assertSame('19', $this->people()->value(new Raw('SUM(visits)')));
        $this->assertSame('24', $this->people()->value(new Raw('SUM(visits) + %d AS total', [5])));
        $this->assertSame('1', $this->people()->where('id', 1)->value('options->size->w'));
        $this->assertNull($this->people()->where('id', 3)->value('nickname'));
        $this->assertNull($this->people()->where('id', 99)->value('name'));

        // The select is used if there is one.
        $grouped = $this->orders()->select(['person_id', 'SUM(price)' => 'total'])->groupBy('person_id')->orderBy('total', 'DESC');
        $this->assertSame('80', $grouped->value('total'));
    }

    public function testValueWorksInEveryFetchMode(): void
    {
        foreach ([\OBJECT, \OBJECT_K, \ARRAY_A, \ARRAY_N, stdClass::class] as $mode) {
            $query = $this->people()->setFetchMode($mode)->where('id', 1);
            $this->assertSame('Ann', $query->value('name'));
            $this->assertSame(['Ann'], $query->pluck('name'));
            $this->assertTrue($query->exists());
            $this->assertSame($mode, $query->getFetchMode());
        }
    }

    public function testValueNeedsTheColumnToBeSelected(): void
    {
        $this->expectException(Exception::class);
        $this->people()->select('id')->value('name');
    }

    public function testReadingDoesNotChangeTheQuery(): void
    {
        $query  = $this->people()->where('visits', '>', 2)->orderBy('id');
        $before = $query->toRawSql();

        $query->value('name');
        $query->pluck('name', 'id');
        $query->exists();
        $query->doesntExist();
        $query->paginate(2);
        $query->simplePaginate(2);
        $query->chunk(2, fn() => null);
        $query->chunkById(2, fn() => null);
        $query->each(fn() => null);
        iterator_to_array($query->lazy(2));
        iterator_to_array($query->cursor());

        $this->assertSame($before, $query->toRawSql());
        $this->assertCount(4, $query->get());
    }

    /** @dataProvider prefixes */
    public function testPluck(?string $prefix): void
    {
        $this->prefix = $prefix;
        $this->assertSame(['Ann', 'Bob', 'Cat', 'dan'], $this->people()->orderBy('id')->pluck('name'));
        $this->assertSame([1 => 'Ann', 2 => 'Bob'], $this->people()->where('id', '<', 3)->pluck('name', 'id'));
        $this->assertSame(['Ann', 'Bobby', null, 'Dan'], $this->people()->orderBy('id')->pluck('nickname'));
        $this->assertSame([], $this->people()->where('id', 99)->pluck('name'));
        $this->assertSame(['Ann' => '1'], $this->people()->where('id', 1)->pluck('options->size->w', 'name'));
        $this->assertSame(['ANN' => '6'], $this->people()->where('id', 1)->pluck(new Raw('visits + %d', [1]), new Raw('UPPER(name)')));

        // Two columns with the same name.
        $joined = $this->orders()->join($this->t('people'), $this->t('people.id'), '=', $this->t('orders.person_id'));
        $this->assertSame(
            [1 => '1', 2 => '1', 3 => '2', 4 => '4'],
            $joined->orderBy($this->t('orders.id'))->pluck($this->t('people.id'), $this->t('orders.id'))
        );

        $distinct = $this->people()->selectDistinct('visits')->orderBy('visits');
        $this->assertSame(['3', '5', '8'], $distinct->pluck('visits'));
    }

    /** @dataProvider prefixes */
    public function testExists(?string $prefix): void
    {
        $this->prefix = $prefix;
        $this->assertTrue($this->people()->where('name', 'Ann')->exists());
        $this->assertFalse($this->people()->where('name', 'Ann')->doesntExist());
        $this->assertFalse($this->people()->where('name', 'Zed')->exists());
        $this->assertTrue($this->people()->where('name', 'Zed')->doesntExist());
        $this->assertFalse($this->people()->limit(0)->exists());
        $this->assertTrue($this->people()->orderBy('id')->exists());

        $totals = $this->orders()->select(['person_id', 'SUM(price)' => 'total'])->groupBy('person_id');
        $this->assertTrue((clone $totals)->having('total', '>', 50)->exists());
        $this->assertFalse((clone $totals)->having('total', '>', 500)->exists());

        $this->people()->where('id', 1)->exists();
        $this->assertSame('SELECT 1 AS pixie_exists FROM shop_people WHERE id = 1 LIMIT 1', $this->db->last_query);
    }

    /** @dataProvider prefixes */
    public function testChunk(?string $prefix): void
    {
        $this->prefix = $prefix;
        $seen = [];
        $done = $this->people()->orderBy('id')->chunk(3, function (array $rows, int $page) use (&$seen) {
            $seen[$page] = array_column($rows, 'name');
        });
        $this->assertTrue($done);
        $this->assertSame([1 => ['Ann', 'Bob', 'Cat'], 2 => ['dan']], $seen);

        // The last page being full must not give an empty page.
        $pages = 0;
        $this->people()->orderBy('id')->chunk(2, function (array $rows) use (&$pages) {
            $this->assertCount(2, $rows);
            $pages++;
        });
        $this->assertSame(2, $pages);

        $pages = 0;
        $this->assertFalse($this->people()->orderBy('id')->chunk(1, function () use (&$pages) {
            return ++$pages < 2;
        }));
        $this->assertSame(2, $pages);
    }

    /** @dataProvider prefixes */
    public function testPagesRespectLimitAndOffset(?string $prefix): void
    {
        $this->prefix = $prefix;
        foreach ([1, 2, 3, 50] as $size) {
            $ids   = [];
            $byId  = [];
            $query = fn() => $this->people()->orderBy('id')->limit(2)->offset(1);
            $query()->chunk($size, function (array $rows) use (&$ids) {
                $ids = array_merge($ids, array_column($rows, 'id'));
            });
            $query()->chunkById($size, function (array $rows) use (&$byId) {
                $byId = array_merge($byId, array_column($rows, 'id'));
            });
            $this->assertSame(['2', '3'], $ids, "chunk({$size})");
            $this->assertSame(['2', '3'], $byId, "chunkById({$size})");
        }
    }

    public function testChunkNeedsAnOrder(): void
    {
        $this->expectException(Exception::class);
        $this->people()->chunk(2, fn() => null);
    }

    /** @dataProvider badSizes */
    public function testPageSizeMustBePositive(string $method, int $size): void
    {
        $this->expectException(Exception::class);
        $query = $this->people()->orderBy('id');
        in_array($method, ['chunk', 'chunkById'], true) ? $query->{$method}($size, fn() => null) : $query->{$method}($size);
    }

    public static function badSizes(): array
    {
        return [['chunk', 0], ['chunkById', -1], ['lazy', 0], ['paginate', 0], ['simplePaginate', -5]];
    }

    public function testAWrittenQueryCanNotBePaged(): void
    {
        $this->assertSame('Ann', $this->people()->query('SELECT * FROM shop_people ORDER BY id')->value('name'));
        $this->assertTrue($this->people()->query('SELECT * FROM shop_people')->exists());

        $this->expectException(Exception::class);
        $this->people()->orderBy('id')->query('SELECT * FROM shop_people')->chunk(2, fn() => null);
    }

    /** @dataProvider prefixes */
    public function testChunkByIdWhileDeleting(?string $prefix): void
    {
        $this->prefix = $prefix;
        $seen = [];
        $this->people()->where('visits', 3)->orWhere('visits', 5)->chunkById(1, function (array $rows) use (&$seen) {
            $seen[] = $rows[0]->name;
            $this->people()->where('id', $rows[0]->id)->delete();
        });

        // The OR must not let the last row back in.
        $this->assertSame(['Ann', 'Bob', 'dan'], $seen);
        $this->assertSame(['Cat'], $this->people()->pluck('name'));
    }

    /** @dataProvider prefixes */
    public function testChunkByIdWithAnotherColumn(?string $prefix): void
    {
        $this->prefix = $prefix;
        $seen = [];
        $this->people()->select([$this->t('people.name') => 'who'])->orderBy('visits')
            ->chunkById(3, function (array $rows, int $page) use (&$seen) {
                $seen[$page] = array_column($rows, 'who');
            }, $this->t('people.name'), 'who');
        $this->assertSame([1 => ['Ann', 'Bob', 'Cat'], 2 => ['dan']], $seen);

        $this->assertFalse($this->people()->chunkById(1, fn() => false));
    }

    public function testChunkByIdKeepsAwkwardConditions(): void
    {
        $items = [];
        $this->orders()->where('item', '50% off  bag')->orWhereRaw("item LIKE 'R%'")->chunkById(1, function (array $rows) use (&$items) {
            $items[] = $rows[0]->item;
        });
        $this->assertSame(['Rod', 'Reel', '50% off  bag'], $items);
    }

    public function testChunkByIdNeedsTheColumn(): void
    {
        $this->expectException(Exception::class);
        $this->people()->select('name')->chunkById(2, fn() => null);
    }

    public function testChunkByIdNeedsAUniqueColumn(): void
    {
        $this->expectException(Exception::class);
        $this->people()->setFetchMode(\ARRAY_A)->select(['MIN(visits)' => 'id'])->chunkById(1, fn() => null, 'visits', 'id');
    }

    /** @dataProvider prefixes */
    public function testEachLazyAndCursor(?string $prefix): void
    {
        $this->prefix = $prefix;
        $names = ['Ann', 'Bob', 'Cat', 'dan'];

        $seen = [];
        $this->assertTrue($this->people()->orderBy('id')->each(function ($row, int $index) use (&$seen) {
            $seen[$index] = $row->name;
        }, 3));
        $this->assertSame($names, $seen);
        $this->assertFalse($this->people()->orderBy('id')->each(fn($row) => 'Bob' !== $row->name));

        $before = $this->db->num_queries;
        $lazy   = $this->people()->orderBy('id')->lazy(2);
        $this->assertInstanceOf(Generator::class, $lazy);
        $this->assertSame($before, $this->db->num_queries);
        $this->assertSame('Ann', $lazy->current()->name);
        $this->assertSame($before + 1, $this->db->num_queries);
        $this->assertSame($names, array_column(iterator_to_array($lazy), 'name'));

        $before = $this->db->num_queries;
        $this->assertSame($names, array_column(iterator_to_array($this->people()->orderBy('id')->cursor()), 'name'));
        $this->assertSame($before + 1, $this->db->num_queries);
        $this->assertSame([], iterator_to_array($this->people()->where('id', 99)->cursor()));
    }

    public function testPagesUseTheFetchMode(): void
    {
        foreach ([\OBJECT, \OBJECT_K, \ARRAY_A, \ARRAY_N, stdClass::class] as $mode) {
            $query    = $this->people()->setFetchMode($mode)->orderBy('id')->limit(2);
            $expected = $query->get();

            $query->chunk(10, fn(array $rows) => $this->assertEquals($expected, $rows, "chunk {$mode}"));
            $query->chunkById(10, fn(array $rows) => $this->assertEquals($expected, $rows, "chunkById {$mode}"));
            $this->assertEquals(array_values($expected), iterator_to_array($query->lazy()), "lazy {$mode}");
            $this->assertEquals(array_values($expected), iterator_to_array($query->cursor()), "cursor {$mode}");
            $this->assertEquals($expected, $query->paginate(2)->items(), "paginate {$mode}");
        }
    }

    public function testForPage(): void
    {
        $this->assertSame(['3', '4'], $this->people()->orderBy('id')->forPage(2, 2)->pluck('id'));
        $this->assertSame(['1', '2'], $this->people()->orderBy('id')->forPage(0, 2)->pluck('id'));
        $this->assertStringEndsWith('LIMIT 15 OFFSET 30', $this->people()->forPage(3)->toRawSql());
    }

    /** @dataProvider prefixes */
    public function testPaginate(?string $prefix): void
    {
        $this->prefix = $prefix;
        $first = $this->people()->orderBy('id')->paginate(3);
        $this->assertInstanceOf(Paginator::class, $first);
        $this->assertSame([3, 4, 1, 2, true, 3], [
            $first->perPage(), $first->total(), $first->currentPage(), $first->lastPage(), $first->hasMorePages(), count($first),
        ]);

        $last = $this->people()->orderBy('id')->paginate(3, 2);
        $this->assertSame(['dan'], array_column(iterator_to_array($last), 'name'));
        $this->assertFalse($last->hasMorePages());

        $exact = $this->people()->orderBy('id')->paginate(2, 2);
        $this->assertFalse($exact->hasMorePages());
        $this->assertSame(2, $exact->lastPage());

        $past = $this->people()->orderBy('id')->paginate(3, 9);
        $this->assertSame([[], 4, false], [$past->items(), $past->total(), $past->hasMorePages()]);

        $none = $this->people()->where('id', 99)->paginate();
        $this->assertSame([[], 0, 1, false], [$none->items(), $none->total(), $none->lastPage(), $none->hasMorePages()]);
        $this->assertSame(1, $this->people()->paginate(2, -3)->currentPage());
    }

    /** @dataProvider prefixes */
    public function testPaginateCounts(?string $prefix): void
    {
        $this->prefix = $prefix;

        // Both tables have an id.
        $joined = $this->orders()->join($this->t('people'), $this->t('people.id'), '=', $this->t('orders.person_id'));
        $this->assertSame(4, $joined->paginate(1)->total());

        $grouped = $this->orders()->select(['person_id', 'SUM(price)' => 'total'])->groupBy('person_id');
        $this->assertSame(3, $grouped->paginate(1)->total());
        $this->assertSame(1, (clone $grouped)->having('total', '>', 10)->paginate(1)->total());
        $this->assertSame(3, $this->people()->selectDistinct('visits')->paginate(1)->total());
        $this->assertSame(4, $this->people()->limit(1)->paginate(2)->total());
        $this->assertSame(2, $this->people()->select('id')->where('id', 1)
            ->union($this->people()->select('id')->where('id', 2))->paginate(1)->total());
    }

    /** @dataProvider prefixes */
    public function testSimplePaginate(?string $prefix): void
    {
        $this->prefix = $prefix;
        $page = $this->people()->orderBy('id')->simplePaginate(2);
        $this->assertSame(['1', '2'], array_column($page->items(), 'id'));
        $this->assertTrue($page->hasMorePages());
        $this->assertNull($page->total());
        $this->assertNull($page->lastPage());

        $page = $this->people()->orderBy('id')->simplePaginate(2, 2);
        $this->assertSame(['3', '4'], array_column($page->items(), 'id'));
        $this->assertFalse($page->hasMorePages());

        $keyed = $this->people()->setFetchMode(\OBJECT_K)->orderBy('id')->simplePaginate(2, 1);
        $this->assertSame([1, 2], array_keys($keyed->items()));
    }

    public function testPaginatorAsJson(): void
    {
        $page = $this->people()->select('id')->orderBy('id')->paginate(1, 2);
        $this->assertSame(
            '{"items":[{"id":"2"}],"per_page":1,"current_page":2,"last_page":4,"has_more_pages":true,"total":4}',
            json_encode($page)
        );
    }

    public function testToSql(): void
    {
        $query = $this->orders()->where('item', '50% off  bag')->where('price', 5);
        $this->assertSame('SELECT * FROM shop_orders WHERE item = %s AND price = %d', $query->toSql());
        $this->assertSame("SELECT * FROM shop_orders WHERE item = '50% off  bag' AND price = 5", $query->toRawSql());
    }

    public function testDumpAndDd(): void
    {
        $query = $this->people()->where('id', 1);
        $dumped = null;
        $old    = VarDumper::setHandler(function ($value) use (&$dumped) {
            $dumped = $value;
        });
        $this->assertSame($query, $query->dump());
        VarDumper::setHandler($old);
        $this->assertSame('SELECT * FROM shop_people WHERE id = 1', $dumped);

        // dd() ends the process, so it needs its own.
        $code = 'require "vendor/autoload.php"; define("OBJECT", "OBJECT"); define("ARRAY_A", "ARRAY_A");'
            . 'class wpdb { public $prefix = ""; public function remove_placeholder_escape($sql) { return $sql; } }'
            . '(new Pixie\QueryBuilder\QueryBuilderHandler(new Pixie\Connection(new wpdb())))->table("foo")->dd(); echo "carried on";';
        exec(PHP_BINARY . ' -d xdebug.mode=off -r ' . escapeshellarg($code) . ' 2>&1', $lines, $exit);
        $output = implode("\n", $lines);
        $this->assertStringContainsString('SELECT * FROM foo', $output);
        $this->assertStringNotContainsString('carried on', $output);
        $this->assertSame(1, $exit);
    }
}
