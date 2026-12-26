<?php

declare(strict_types=1);

/**
 * Tests that every value is bound to its own placeholder, using WPDB's own prepare().
 *
 * @since 0.2.2
 * @author Glynn Quelch <glynn.quelch@gmail.com>
 */

namespace Pixie\Tests\QueryBuilderHandler;

use Pixie\Binding;
use WP_UnitTestCase;
use Pixie\Connection;
use Pixie\QueryBuilder\Raw;
use Pixie\QueryBuilder\QueryBuilderHandler;

class TestCriteriaBindings extends WP_UnitTestCase
{
    /** @var \wpdb */
    private $wpdb;

    public function setUp(): void
    {
        parent::setUp();
        global $wpdb;
        $this->wpdb = $wpdb;

        $wpdb->query('CREATE TABLE IF NOT EXISTS mock_bindings (
            id int unsigned NOT NULL auto_increment,
            name varchar(100) NULL,
            state varchar(100) NULL,
            total int NULL,
            PRIMARY KEY (id)
        )');
        $wpdb->query('DELETE FROM mock_bindings');
        foreach (
            [
            [1, 'one', null, 0],
            [2, 'two', null, 5],
            [3, 'three', 'done', 5],
            [4, 'two  spaces', 'done', 7],
            [5, 'two spaces', 'done', 7],
            ] as [$id, $name, $state, $total]
        ) {
            $wpdb->insert('mock_bindings', compact('id', 'name', 'state', 'total'));
        }
    }

    private function qb(): QueryBuilderHandler
    {
        return (new QueryBuilderHandler(new Connection($this->wpdb)))->table('mock_bindings');
    }

    /** @return int[] */
    private function ids(QueryBuilderHandler $query): array
    {
        return array_map('intval', array_column($query->orderBy('id')->get(), 'id'));
    }

    private function rawSql(QueryBuilderHandler $query): string
    {
        return $this->wpdb->remove_placeholder_escape($query->getQuery()->getRawSql());
    }

    /** @testdox A value after whereNull() should be bound to its own placeholder. */
    public function testWhereNullThenValue(): void
    {
        $query = $this->qb()->whereNull('state')->where('total', 5)->where('name', 'two');

        $this->assertSame([5, 'two'], $query->getQuery()->getBindings());
        $this->assertSame(
            "SELECT * FROM mock_bindings WHERE state IS NULL AND total = 5 AND name = 'two'",
            $this->rawSql($query)
        );
        $this->assertSame([2], $this->ids($query));
    }

    /** @testdox Every null check should be usable before, between and after bound values. */
    public function testNullChecksInAnyPosition(): void
    {
        $this->assertSame([2], $this->ids($this->qb()->where('total', 5)->whereNull('state')));
        $this->assertSame([3], $this->ids($this->qb()->whereNotNull('state')->where('total', 5)));
        $this->assertSame([1, 2, 3], $this->ids($this->qb()->where('id', 3)->orWhereNull('state')->orWhere('id', 2)));
        $this->assertSame([1, 3, 4, 5], $this->ids($this->qb()->where('id', 1)->orWhereNotNull('state')->orWhere('id', 3)));
        $this->assertSame([2], $this->ids($this->qb()->where(function ($nested) {
            $nested->whereNull('state')->where('total', 5);
        })->where('name', 'two')));
    }

    /** @testdox delete() with a null check should only remove the matching rows. */
    public function testDeleteWithNullCheck(): void
    {
        $this->assertSame(1, $this->qb()->whereNull('state')->where('total', 5)->delete());
        $this->assertSame([1, 3, 4, 5], $this->ids($this->qb()));
    }

    /** @testdox update() with a null check should only change the matching rows. */
    public function testUpdateWithNullCheck(): void
    {
        $this->assertSame(1, $this->qb()->whereNull('state')->where('total', 5)->update(['name' => 'changed']));
        $this->assertSame([2], $this->ids($this->qb()->where('name', 'changed')));
    }

    /** @testdox A raw condition with its own bindings should not take the value of the next condition. */
    public function testRawConditionThenValue(): void
    {
        $query = $this->qb()->where(new Raw('total = %d', [5]))->where('name', 'three');

        $this->assertSame(['three'], $query->getQuery()->getBindings());
        $this->assertSame([3], $this->ids($query));
    }

    /** @testdox A raw key inside a nested condition should keep its operator and value. */
    public function testNestedRawKeyKeepsOperatorAndValue(): void
    {
        $query = $this->qb()->where(function ($nested) {
            $nested->where(new Raw('UPPER(name)'), '=', 'ONE')->orWhere(new Raw('total + %d', [1]), '=', 8);
        });

        $this->assertSame(
            "SELECT * FROM mock_bindings WHERE (UPPER(name) = 'ONE' OR total + 1 = 8)",
            $this->rawSql($query)
        );
        $this->assertSame([1, 4, 5], $this->ids($query));
    }

    /** @testdox having() with a raw key should keep its operator and value. */
    public function testHavingRawKeyKeepsOperatorAndValue(): void
    {
        $query = $this->qb()->select('total')->groupBy('total')->having(new Raw('COUNT(*)'), '>', 1)->orderBy('total');

        $this->assertStringContainsString('HAVING COUNT(*) > 1', $this->rawSql($query));
        $this->assertSame(['5', '7'], array_column($query->get(), 'total'));
    }

    /** @testdox Whitespace inside a value should never be altered. */
    public function testWhitespaceInValuesIsKept(): void
    {
        $this->assertSame([4], $this->ids($this->qb()->where(new Raw('name = %s', ['two  spaces']))));
        $this->assertSame([4], $this->ids($this->qb()->where(new Raw('name = "two  spaces"'))));

        $awkward = "it's  \"a\"  \\  b\n\n c";
        $this->wpdb->insert('mock_bindings', ['id' => 6, 'name' => $awkward]);
        $this->assertSame([6], $this->ids($this->qb()->where(new Raw('name = %s', [$awkward]))));
        $this->assertSame([6], $this->ids($this->qb()->whereIn('name', [new Raw('%s', [$awkward])])));
    }

    /** @testdox update() should bind the values of a raw expression. */
    public function testUpdateWithRawBindings(): void
    {
        $this->qb()->where('id', 2)->update(['total' => new Raw('total + %d', [10]), 'name' => 'raised']);

        $row = $this->qb()->find(2);
        $this->assertSame('15', $row->total);
        $this->assertSame('raised', $row->name);
    }

    /** @testdox whereBetween() should accept Binding and Raw limits. */
    public function testBetweenWithBindingAndRaw(): void
    {
        $query = $this->qb()->whereBetween('total', Binding::asInt('5'), new Raw('%d + 1', [5]))->whereNotNull('state');

        $this->assertSame(['5'], $query->getQuery()->getBindings());
        $this->assertSame([3], $this->ids($query));
    }
}
