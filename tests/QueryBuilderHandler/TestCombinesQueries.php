<?php

declare(strict_types=1);

/**
 * Tests for unions, sub queries as tables and locks.
 *
 * @since 1.0.0
 * @author Glynn Quelch <glynn.quelch@gmail.com>
 */

namespace Pixie\Tests\QueryBuilderHandler;

use Exception;
use WP_UnitTestCase;
use Pixie\QueryBuilder\Raw;
use Pixie\Tests\ShopTablesTrait;

class TestCombinesQueries extends WP_UnitTestCase
{
    use ShopTablesTrait;

    /** @dataProvider prefixes */
    public function testUnion(?string $prefix): void
    {
        $this->prefix = $prefix;
        $query = $this->people()->select('visits')->where('id', 2)
            ->union($this->people()->select('visits')->where('name', 'dan'));

        $this->assertSql(
            "SELECT visits FROM shop_people WHERE id = 2 UNION SELECT visits FROM shop_people WHERE name = 'dan'",
            $query
        );
        $this->assertSame(['3'], array_column($query->get(), 'visits'));

        $all = $this->people()->select('visits')->where('id', 2)
            ->unionAll(fn($sub) => $sub->from($this->t('people'))->select('visits')->where('id', 4));
        $this->assertStringContainsString(' UNION ALL SELECT ', $all->toRawSql());
        $this->assertSame(['3', '3'], array_column($all->get(), 'visits'));
    }

    /** @dataProvider prefixes */
    public function testUnionOrderAndLimitApplyToTheWholeResult(?string $prefix): void
    {
        $this->prefix = $prefix;
        $query = $this->people()->select(['id', 'name'])->where('id', '<', 3)
            ->union($this->people()->select(['id', 'name'])->where('id', '>', 2))
            ->orderBy('id', 'DESC')->limit(2)->offset(1);

        $this->assertSame(['3', '2'], array_column($query->get(), 'id'));
    }

    /** @dataProvider prefixes */
    public function testUnionKeepsTheLimitOfTheOtherQuery(?string $prefix): void
    {
        $this->prefix = $prefix;
        $query = $this->people()->select('id')->where('id', 1)
            ->union($this->people()->select('id')->orderBy('id', 'DESC')->limit(1));

        $this->assertStringContainsString('UNION (SELECT id FROM shop_people ORDER BY id DESC LIMIT 1)', $query->toRawSql());
        $this->assertIds([1, 4], $query);
    }

    /** @dataProvider prefixes */
    public function testUnionsCanBeChainedAndNested(?string $prefix): void
    {
        $this->prefix = $prefix;
        $one = fn(int $id) => $this->people()->select('id')->where('id', $id);

        $this->assertIds([1, 2, 3], $one(1)->union($one(2))->unionAll($one(3)));
        $this->assertIds([1, 2, 3], $one(1)->union($one(2)->unionAll($one(3))));
        $this->assertIds([1, 9], $one(1)->union(new Raw('SELECT %d', [9])));
        $this->assertIds([1, 8], $one(1)->union('SELECT 8'));
        $this->assertSame(3, $one(1)->union($one(2))->union($one(3))->count());
        $this->assertTrue($one(99)->union($one(2))->exists());
        $this->assertFalse($one(99)->union($one(98))->exists());
        $this->assertSame(['1', '2'], $one(1)->union($one(2))->orderBy('id')->pluck('id'));
    }

    /** @dataProvider prefixes */
    public function testFromSub(?string $prefix): void
    {
        $this->prefix = $prefix;
        $query = $this->builder()
            ->fromSub($this->people()->select(['id', 'visits'])->where('visits', '<', 6), 'quiet')
            ->where('quiet.visits', '>', 3);

        $alias = $prefix ? 'shop_quiet' : 'quiet';
        $this->assertSql(
            "SELECT * FROM (SELECT id, visits FROM shop_people WHERE visits < 6) AS {$alias} WHERE {$alias}.visits > 3",
            $query
        );
        $this->assertIds([1], $query);
        $this->assertSame(3, $this->builder()->fromSub(fn($sub) => $sub->from($this->t('orders'))->where('price', '>=', 10), 'big')->count());
    }

    /** @dataProvider prefixes */
    public function testJoinSub(?string $prefix): void
    {
        $this->prefix = $prefix;
        $totals = fn() => $this->orders()->select(['person_id', 'SUM(price)' => 'total'])->groupBy('person_id');
        $people = fn() => $this->people()->select([$this->t('people.id'), 'totals.total'])->orderBy($this->t('people.id'));

        $inner = $people()->joinSub($totals(), 'totals', 'totals.person_id', '=', $this->t('people.id'));
        $this->assertSame([80, 10, 5], array_map('intval', array_column($inner->get(), 'total')));
        $this->assertIds([1], $people()->joinSub($totals(), 'totals', 'totals.person_id', '=', $this->t('people.id'))
            ->where('totals.total', '>', 10));

        $left = $people()->leftJoinSub($totals(), 'totals', 'totals.person_id', '=', $this->t('people.id'))->get();
        $this->assertCount(4, $left);
        $this->assertNull($left[2]->total);

        $right = $this->people()->select('totals.person_id')->where('totals.person_id', '!=', 4)
            ->rightJoinSub($totals(), 'totals', function ($join) {
                $join->on('totals.person_id', '=', $this->t('people.id'));
            })->get();
        $this->assertCount(2, $right);
    }

    /** @dataProvider prefixes */
    public function testLocks(?string $prefix): void
    {
        $this->prefix = $prefix;
        $update = $this->people()->where('id', 1)->orderBy('id')->limit(1)->lockForUpdate();
        $shared = $this->people()->where('id', 2)->sharedLock();

        $this->assertSql('SELECT * FROM shop_people WHERE id = 1 ORDER BY id ASC LIMIT 1 FOR UPDATE', $update);
        $this->assertSql('SELECT * FROM shop_people WHERE id = 2 LOCK IN SHARE MODE', $shared);
        $this->assertIds([1], $update);
        $this->assertIds([2], $shared);
        $this->assertTrue($this->people()->lockForUpdate()->exists());
        $this->assertSame('Ann', $this->people()->where('id', 1)->lockForUpdate()->value('name'));
        $this->assertSame(4, $this->people()->lockForUpdate()->orderBy('id')->paginate(2)->total());
    }

    public function testAUnionCanNotBeLocked(): void
    {
        $this->expectException(Exception::class);
        $this->people()->union($this->people())->lockForUpdate()->get();
    }
}
