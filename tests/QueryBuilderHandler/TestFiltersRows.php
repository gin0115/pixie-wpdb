<?php

declare(strict_types=1);

/**
 * Tests for the conditions and ordering added in 1.0.0.
 *
 * @since 1.0.0
 * @author Glynn Quelch <glynn.quelch@gmail.com>
 */

namespace Pixie\Tests\QueryBuilderHandler;

use Exception;
use WP_UnitTestCase;
use Pixie\QueryBuilder\Raw;
use Pixie\Tests\ShopTablesTrait;

class TestFiltersRows extends WP_UnitTestCase
{
    use ShopTablesTrait;

    /** @dataProvider prefixes */
    public function testWhereColumn(?string $prefix): void
    {
        $this->prefix = $prefix;
        $price = $this->t('orders.price');
        $cost  = $this->t('orders.cost');

        $this->assertSql(
            'SELECT * FROM shop_orders WHERE shop_orders.price > shop_orders.cost',
            $this->orders()->whereColumn($price, '>', $cost)
        );
        $this->assertIds([1, 4], $this->orders()->whereColumn($price, '>', $cost));
        $this->assertIds([2], $this->orders()->whereColumn($price, $cost));
        $this->assertIds([2, 3], $this->orders()->whereColumn($price, $cost)->orWhereColumn($price, '<', $cost));
        $this->assertIds([1], $this->orders()->whereColumn($price, '>', $cost)->where('person_id', 1));
        $this->assertIds([4], $this->orders()->whereColumn([[$price, '>', $cost], ['id', 'person_id'], [$price, '!=', $cost]])
            ->where('id', 4));
        $this->assertIds([2, 4], $this->orders()->where('id', 2)->orWhereColumn([['id', 'person_id'], [$price, '<', new Raw('cost + %d', [5])]]));
    }

    public function testWhereColumnNeedsTwoColumns(): void
    {
        $this->expectException(Exception::class);
        $this->orders()->whereColumn('price');
    }

    /** @dataProvider prefixes */
    public function testWhereExists(?string $prefix): void
    {
        $this->prefix = $prefix;
        $orders = fn($query) => $query->from($this->t('orders'))
            ->whereColumn($this->t('orders.person_id'), $this->t('people.id'));

        $this->assertSql(
            'SELECT * FROM shop_people WHERE EXISTS (SELECT * FROM shop_orders WHERE shop_orders.person_id = shop_people.id)',
            $this->people()->whereExists($orders)
        );
        $this->assertIds([1, 2, 4], $this->people()->whereExists($orders));
        $this->assertIds([3], $this->people()->whereNotExists($orders));
        $this->assertIds([1, 2, 3, 4], $this->people()->where('id', 3)->orWhereExists($orders));
        $this->assertIds([1, 3], $this->people()->where('id', 1)->orWhereNotExists($orders));
        $this->assertIds([1, 4], $this->people()->whereExists($orders)->where('id', '!=', 2));

        // A closure returning a new query, a builder, raw and a string.
        $this->assertIds([1], $this->people()->whereExists(fn($query) => $query->table($this->t('orders'))
            ->whereColumn('person_id', $this->t('people.id'))->where('price', 30)));
        $this->assertIds([1, 2, 3, 4], $this->people()->whereExists($this->orders()->where('item', '50% off  bag')));
        $this->assertIds([], $this->people()->whereExists(new Raw('SELECT 1 FROM shop_orders WHERE price > %d', [500])));
        $this->assertIds([1, 2, 3, 4], $this->people()->whereExists('SELECT 1'));

        // Inside a nested condition.
        $this->assertIds([1, 3], $this->people()->where(function ($query) use ($orders) {
            $query->whereNotExists($orders)->orWhereExists(fn($sub) => $orders($sub)->where('item', 'Rod'));
        }));
    }

    /** @dataProvider prefixes */
    public function testWhereNotBetween(?string $prefix): void
    {
        $this->prefix = $prefix;
        $this->assertSql(
            'SELECT * FROM shop_people WHERE shop_people.visits NOT BETWEEN 4 AND 6',
            $this->people()->whereNotBetween($this->t('people.visits'), 4, 6)
        );
        $this->assertIds([2, 3, 4], $this->people()->whereNotBetween('visits', 4, 6));
        $this->assertIds([2], $this->people()->whereNotBetween('visits', 4, 6)->where('name', 'Bob'));
        $this->assertIds([1, 3], $this->people()->where('id', 1)->orWhereNotBetween('visits', 0, 5));
    }

    /** @dataProvider prefixes */
    public function testWhereLike(?string $prefix): void
    {
        $this->prefix = $prefix;
        $this->assertSql(
            "SELECT * FROM shop_people WHERE shop_people.name LIKE '%a%'",
            $this->people()->whereLike($this->t('people.name'), '%a%')
        );
        $this->assertIds([1, 3, 4], $this->people()->whereLike('name', '%a%'));
        $this->assertIds([4], $this->people()->whereLike('name', 'D%'));
        $this->assertIds([], $this->people()->whereLike('name', 'D%', true));
        $this->assertIds([4], $this->people()->whereLike('name', 'd%', true));
        $this->assertIds([1, 2], $this->people()->where('id', 1)->orWhereLike('name', '_ob'));
        $this->assertIds([2], $this->people()->whereNotLike('name', '%a%'));
        $this->assertIds([2, 3], $this->people()->where('id', 3)->orWhereNotLike('name', '%a%'));
        $this->assertIds([1, 2, 3, 4], $this->people()->whereNotLike('name', 'D%', true));
        $this->assertIds([1, 2, 3], $this->people()->where('id', 1)->orWhereNotLike('name', 'd%', true));
        $this->assertIds([4], $this->orders()->whereLike('item', '50\%%')->where('price', 5));
    }

    /** @dataProvider prefixes */
    public function testWhereAnyAndAll(?string $prefix): void
    {
        $this->prefix = $prefix;
        $columns = [$this->t('people.name'), 'nickname'];

        $this->assertSql(
            "SELECT * FROM shop_people WHERE (shop_people.name = 'Ann' OR nickname = 'Ann') AND visits = 5",
            $this->people()->whereAny($columns, 'Ann')->where('visits', 5)
        );
        $this->assertIds([1, 2], $this->people()->whereAny($columns, 'LIKE', '%b%')->orWhereAll($columns, 'Ann'));
        $this->assertIds([2], $this->people()->whereAny($columns, 'LIKE', '%b%'));
        $this->assertIds([1, 4], $this->people()->whereAll($columns, 'LIKE', '%an%'));
        $this->assertIds([4], $this->people()->whereAll($columns, 'LIKE', '%an%')->where('visits', 3));
        $this->assertIds([2, 3], $this->people()->where('id', 3)->orWhereAny($columns, 'Bobby'));
        $this->assertIds([3], $this->people()->whereAny($columns, null));
    }

    public function testWhereAnyNeedsAColumn(): void
    {
        $this->expectException(Exception::class);
        $this->people()->whereAny([], 'x');
    }

    /** @dataProvider prefixes */
    public function testWhereNullValue(?string $prefix): void
    {
        $this->prefix = $prefix;
        $this->assertSql('SELECT * FROM shop_people WHERE nickname IS NULL', $this->people()->where('nickname', null));
        $this->assertIds([3], $this->people()->where('nickname', null)->where('visits', 8));
        $this->assertIds([1, 2, 4], $this->people()->where('nickname', '!=', null));
        $this->assertIds([1, 2, 4], $this->people()->whereNot('nickname', null));
        $this->assertIds([1, 3], $this->people()->where('id', 1)->orWhere('nickname', null));
    }

    /** @dataProvider prefixes */
    public function testWhereTimeAndOrDates(?string $prefix): void
    {
        $this->prefix = $prefix;
        $seen = $this->t('people.seen');

        $this->assertSql(
            "SELECT * FROM shop_people WHERE TIME(shop_people.seen) >= '12:00:00'",
            $this->people()->whereTime($seen, '>=', '12:00:00')
        );
        $this->assertIds([2, 3], $this->people()->whereTime($seen, '>=', '12:00:00'));
        $this->assertIds([1], $this->people()->whereTime('seen', '09:00:00'));
        $this->assertIds([1, 4], $this->people()->where('id', 4)->orWhereTime('seen', '<', '10:00:00'));
        $this->assertIds([2, 4], $this->people()->where('id', 4)->orWhereDate($seen, '2024-02-20'));
        $this->assertIds([1, 3, 4], $this->people()->where('id', 4)->orWhereDay($seen, 10));
        $this->assertIds([2, 3, 4], $this->people()->where('id', 4)->orWhereMonth($seen, 2));
        $this->assertIds([3, 4], $this->people()->where('id', 4)->orWhereYear($seen, '>', 2024));
        $this->assertIds([1, 3], $this->people()->where(fn($query) => $query->whereDay($seen, 1)->orWhereDay($seen, 10)));
    }

    /** @dataProvider prefixes */
    public function testWhereRaw(?string $prefix): void
    {
        $this->prefix = $prefix;
        $query = $this->people()->whereRaw('visits + %d = %d', [1, 4])->where('name', 'Bob');

        $this->assertSql("SELECT * FROM shop_people WHERE visits + 1 = 4 AND name = 'Bob'", $query);
        $this->assertIds([2], $query);
        $this->assertIds([2, 4], $this->people()->whereRaw('visits = 3'));
        $this->assertIds([1, 3], $this->people()->where('id', 1)->orWhereRaw('visits > %d', [5]));
        $this->assertIds([3], $this->people()->whereRaw(new Raw('visits > %d', [5])));
        $this->assertIds([4], $this->orders()->whereRaw("item LIKE '50%'")->where('price', 5));
        $this->assertIds([4], $this->orders()->whereRaw('item = %s', ['50% off  bag'])->where('price', 5));
        $this->assertIds([1, 2, 4], $this->people()->where(fn($q) => $q->whereRaw('visits = %d', [3])->orWhereRaw('visits = %d', [5])));
    }

    /** @testdox Values must never be able to change the query. */
    public function testValuesAreEscaped(): void
    {
        $attack = "x' OR '1'='1";
        $this->assertIds([], $this->people()->whereLike('name', $attack));
        $this->assertIds([], $this->people()->whereRaw('name = %s', [$attack]));
        $this->assertIds([], $this->people()->whereAny(['name', 'nickname'], $attack));
        $this->assertIds([], $this->people()->whereJsonContains('options->tags', $attack));
        $this->assertIds([], $this->people()->whereExists($this->orders()->where('item', $attack)));
        $this->assertStringContainsString("x\\' OR \\'1\\'=\\'1", $this->people()->whereTime('seen', $attack)->toRawSql());
    }

    /** @dataProvider prefixes */
    public function testWhereJsonContains(?string $prefix): void
    {
        $this->prefix = $prefix;
        $tags = $this->t('people.options') . '->tags';

        $this->assertSql(
            "SELECT * FROM shop_people WHERE JSON_CONTAINS(shop_people.options, '\\\"red\\\"', '$.tags')",
            $this->people()->whereJsonContains($tags, 'red')
        );
        $this->assertIds([1, 2, 4], $this->people()->whereJsonContains($tags, 'red'));
        $this->assertIds([1], $this->people()->whereJsonContains($tags, ['red', 'blue']));
        $this->assertIds([4], $this->people()->whereJsonContains($tags, 'café')->where('visits', 3));
        $this->assertIds([2], $this->people()->whereJsonContains('options->size->w', 3));
        $this->assertIds([2], $this->people()->whereJsonContains('options', ['size' => ['w' => 3]]));
        $this->assertIds([2, 3], $this->people()->where('id', 3)->orWhereJsonContains('options->size->w', 3));
        $this->assertIds([3], $this->people()->whereJsonDoesntContain($tags, 'red'));
        $this->assertIds([1, 3], $this->people()->where('id', 1)->orWhereJsonDoesntContain($tags, 'red'));
    }

    /** @dataProvider prefixes */
    public function testWhereJsonLength(?string $prefix): void
    {
        $this->prefix = $prefix;
        $tags = $this->t('people.options') . '->tags';

        $this->assertSql(
            "SELECT * FROM shop_people WHERE JSON_LENGTH(shop_people.options, '$.tags') > 1",
            $this->people()->whereJsonLength($tags, '>', 1)
        );
        $this->assertIds([1, 4], $this->people()->whereJsonLength($tags, '>', 1));
        $this->assertIds([3], $this->people()->whereJsonLength($tags, 0));
        $this->assertIds([1, 2], $this->people()->whereJsonLength('options', 2));
        $this->assertIds([2, 3], $this->people()->where('id', 2)->orWhereJsonLength($tags, 0));
    }

    public function testJsonSelectorsInNestedAndNullChecks(): void
    {
        $this->assertIds([2], $this->people()->where(fn($query) => $query->where('options->size->w', 3)));
        $this->assertIds([3, 4], $this->people()->whereNull('options->size'));
        $this->assertIds([1, 2], $this->people()->whereNotNull('options->size'));
    }

    public function testWhereFullText(): void
    {
        $this->db->query('CREATE TABLE IF NOT EXISTS shop_posts (id int unsigned NOT NULL, title varchar(100), body text,
            PRIMARY KEY (id), FULLTEXT KEY words (title, body)) ENGINE=MyISAM');
        $this->db->query('DELETE FROM shop_posts');
        $this->insert('shop_posts', ['id', 'title', 'body'], [
            [1, 'Catching carp', 'Using boilies from the margin'],
            [2, 'River trout', 'Upstream with a nymph'],
            [3, 'Winter pike', 'Deadbaits and patience'],
            [4, 'Carp rigs', 'Hooks and hair rigs explained'],
            [5, 'Sea bass', 'Lures over rocky ground'],
        ]);

        foreach ([null, 'shop_'] as $this->prefix) {
            $posts = fn() => $this->builder()->table($this->t('posts'));
            $this->assertSql(
                "SELECT * FROM shop_posts WHERE MATCH (shop_posts.title, body) AGAINST ('carp' IN NATURAL LANGUAGE MODE)",
                $posts()->whereFullText([$this->t('posts.title'), 'body'], 'carp')
            );
            $this->assertIds([1, 4], $posts()->whereFullText(['title', 'body'], 'carp'));
            $this->assertIds([1], $posts()->whereFullText(['title', 'body'], '+carp -rigs', true));
            $this->assertIds([1, 2, 4], $posts()->where('id', 2)->orWhereFullText(['title', 'body'], 'carp'));
        }
    }

    /** @dataProvider prefixes */
    public function testHaving(?string $prefix): void
    {
        $this->prefix = $prefix;
        $totals = fn() => $this->orders()
            ->select(['person_id' => 'id', 'SUM(price)' => 'total'])
            ->groupBy('person_id');

        $this->assertSql(
            'SELECT person_id AS id, SUM(price) AS total FROM shop_orders GROUP BY person_id HAVING total BETWEEN 6 AND 20',
            $totals()->havingBetween('total', 6, 20)
        );
        $this->assertIds([2], $totals()->havingBetween('total', 6, 20));
        $this->assertIds([1, 2], $totals()->having('total', '=', 80)->orHavingBetween('total', 6, 20));
        $this->assertIds([1, 2], $totals()->havingRaw('SUM(price) > %d', [5]));
        $this->assertIds([2], $totals()->havingRaw('SUM(price) > %d', [5])->having('total', '<', 50));
        $this->assertIds([1, 4], $totals()->having('total', '=', 80)->orHavingRaw('SUM(price) = %d', [5]));

        $nicknames = fn() => $this->people()->select(['MAX(id)' => 'id', 'nickname'])->groupBy('nickname');
        $this->assertIds([3], $nicknames()->havingNull('nickname'));
        $this->assertIds([1, 2, 4], $nicknames()->havingNotNull('nickname'));
        $this->assertIds([1, 3], $nicknames()->having('nickname', '=', 'Ann')->orHavingNull('nickname'));
        $this->assertIds([1, 2, 3, 4], $nicknames()->havingNull('nickname')->orHavingNotNull('nickname'));
    }

    /** @dataProvider prefixes */
    public function testOrdering(?string $prefix): void
    {
        $this->prefix = $prefix;
        $seen = $this->t('people.seen');

        $this->assertSql('SELECT * FROM shop_people ORDER BY shop_people.seen DESC', $this->people()->latest($seen));
        $this->assertSql('SELECT * FROM shop_people ORDER BY created_at DESC', $this->people()->latest());
        $this->assertSql('SELECT * FROM shop_people ORDER BY created_at ASC', $this->people()->oldest());
        $this->assertSame(['3', '2', '1', '4'], $this->people()->latest($seen)->pluck('id'));
        $this->assertSame(['4', '1', '2', '3'], $this->people()->oldest($seen)->pluck('id'));

        $this->assertSame(['3', '1', '2', '4'], $this->people()->orderBy('name', 'DESC')->reorder('visits', 'DESC')->orderBy('id')->pluck('id'));
        $this->assertSql('SELECT * FROM shop_people', $this->people()->orderBy('name')->reorder());
        $this->assertSql('SELECT * FROM shop_people', $this->people()->reorder());
    }

    public function testRandomOrder(): void
    {
        $this->assertSql('SELECT * FROM shop_people ORDER BY RAND() ASC', $this->people()->inRandomOrder());
        $this->assertIds([1, 2, 3, 4], $this->people()->inRandomOrder());
        $this->assertSame(
            $this->people()->inRandomOrder(7)->pluck('id'),
            $this->people()->inRandomOrder(7)->pluck('id')
        );
    }
}
