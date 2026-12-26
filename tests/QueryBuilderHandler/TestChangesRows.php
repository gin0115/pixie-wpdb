<?php

declare(strict_types=1);

/**
 * Tests for counters, inserting from a query and emptying a table.
 *
 * @since 1.0.0
 * @author Glynn Quelch <glynn.quelch@gmail.com>
 */

namespace Pixie\Tests\QueryBuilderHandler;

use Exception;
use WP_UnitTestCase;
use Pixie\QueryBuilder\Raw;
use Pixie\Tests\ShopTablesTrait;

class TestChangesRows extends WP_UnitTestCase
{
    use ShopTablesTrait;

    /** @dataProvider prefixes */
    public function testIncrementAndDecrement(?string $prefix): void
    {
        $this->prefix = $prefix;
        $visits = fn() => $this->people()->orderBy('id')->pluck('visits');

        $this->assertSame(1, $this->people()->where('id', 1)->increment('visits'));
        $this->assertSame(['6', '3', '8', '3'], $visits());
        $this->assertSame(1, $this->people()->where('id', 1)->increment($this->t('people.visits'), 4));
        $this->assertSame(1, $this->people()->where('id', 3)->decrement('visits'));
        $this->assertSame(2, $this->people()->where('visits', 3)->decrement('visits', 2));
        $this->assertSame(['10', '1', '7', '1'], $visits());
        $this->assertSame(1, $this->people()->where('id', 2)->decrement('visits', -5));
        $this->assertSame(['10', '6', '7', '1'], $visits());
        $this->assertNull($this->people()->where('id', 99)->increment('visits'));
        $this->assertSame(4, $this->people()->increment('visits'));
    }

    public function testIncrementWithDecimalsAndOtherColumns(): void
    {
        $this->people()->where('id', 1)->increment('balance', 0.25, ['name' => "O'Ann", 'nickname' => new Raw('UPPER(%s)', ['x'])]);
        $row = $this->people()->find(1);
        $this->assertSame(['10.75', "O'Ann", 'X'], [$row->balance, $row->name, $row->nickname]);
    }

    public function testIncrementNeedsAFiniteAmount(): void
    {
        $this->expectException(Exception::class);
        $this->people()->increment('visits', INF);
    }

    /** @dataProvider prefixes */
    public function testInsertUsing(?string $prefix): void
    {
        $this->prefix = $prefix;
        $added = $this->orders()->insertUsing(
            ['person_id', 'item'],
            $this->people()->select(['id', 'name'])->where('visits', 3)->where('name', '!=', "O'Ann")
        );
        $this->assertSame(2, $added);
        $this->assertSame(['Bob', 'dan'], $this->orders()->where('id', '>', 4)->orderBy('id')->pluck('item'));

        $this->assertSame(1, $this->orders()->insertUsing(['person_id', 'item'], fn($query) => $query
            ->from($this->t('orders'))->select(['person_id', 'item'])->where('item', '50% off  bag')));
        $this->assertSame(2, $this->orders()->where('item', '50% off  bag')->count());
        $this->assertSame(0, $this->orders()->insertUsing(['person_id'], $this->people()->select('id')->where('id', 99)));
    }

    public function testInsertUsingFiresEvents(): void
    {
        $query = $this->orders();
        $after = null;
        $query->registerEvent('after-insert', 'shop_orders', function ($builder, $inserted) use (&$after) {
            $after = $inserted;
        });
        $query->insertUsing(['person_id'], $this->people()->select('id'));
        $this->assertSame(4, $after);

        $query->registerEvent('before-insert', 'shop_orders', fn() => 'stopped');
        $this->assertSame('stopped', $query->insertUsing(['person_id'], $this->people()->select('id')));
        $this->assertSame(8, $this->orders()->count());
    }

    public function testInsertUsingNeedsColumns(): void
    {
        $this->expectException(Exception::class);
        $this->orders()->insertUsing([], $this->people());
    }

    /** @dataProvider prefixes */
    public function testTruncate(?string $prefix): void
    {
        $this->prefix = $prefix;
        $this->assertTrue($this->orders()->truncate());
        $this->assertSame(0, $this->orders()->count());
        $this->assertSame(1, $this->orders()->insert(['person_id' => 1]));
        $this->assertSame(4, $this->people()->count());
    }

    public function testTruncateNeedsOneTable(): void
    {
        $this->expectException(Exception::class);
        $this->builder()->table('shop_orders', 'shop_people')->truncate();
    }
}
