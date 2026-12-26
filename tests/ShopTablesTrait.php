<?php

declare(strict_types=1);

/**
 * A small set of related tables, for checking queries against a real database.
 *
 * @since 1.0.0
 * @author Glynn Quelch <glynn.quelch@gmail.com>
 */

namespace Pixie\Tests;

use Pixie\Connection;
use Pixie\QueryBuilder\QueryBuilderHandler;

trait ShopTablesTrait
{
    /** @var \wpdb */
    private $db;

    /** The prefix the builder is using, null for none. */
    private ?string $prefix = null;

    /**
     * Real tables, as MySQL can not use a temporary table twice in one query.
     */
    public static function wpSetUpBeforeClass(): void
    {
        global $wpdb;
        $wpdb->query('CREATE TABLE IF NOT EXISTS shop_people (
            id int unsigned NOT NULL auto_increment,
            name varchar(100) NULL,
            nickname varchar(100) NULL,
            visits int NOT NULL DEFAULT 0,
            balance decimal(10,2) NOT NULL DEFAULT 0,
            seen datetime NULL,
            options longtext NULL,
            PRIMARY KEY (id)
        )');
        $wpdb->query('CREATE TABLE IF NOT EXISTS shop_orders (
            id int unsigned NOT NULL auto_increment,
            person_id int unsigned NOT NULL,
            item varchar(100) NULL,
            price int NOT NULL DEFAULT 0,
            cost int NOT NULL DEFAULT 0,
            PRIMARY KEY (id)
        )');
    }

    public static function wpTearDownAfterClass(): void
    {
        global $wpdb;
        $wpdb->query('DROP TABLE IF EXISTS shop_people, shop_orders');
    }

    public function setUp(): void
    {
        parent::setUp();
        global $wpdb;
        $this->db     = $wpdb;
        $this->prefix = null;
        $this->db->query('DELETE FROM shop_people');
        $this->db->query('DELETE FROM shop_orders');

        $this->insert('shop_people', ['id', 'name', 'nickname', 'visits', 'balance', 'seen', 'options'], [
            [1, 'Ann', 'Ann', 5, '10.50', '2024-01-10 09:00:00', '{"tags":["red","blue"],"size":{"w":1,"h":2}}'],
            [2, 'Bob', 'Bobby', 3, '0.00', '2024-02-20 12:30:00', '{"tags":["red"],"size":{"w":3}}'],
            [3, 'Cat', null, 8, '7.25', '2025-02-10 18:45:00', '{"tags":[]}'],
            [4, 'dan', 'Dan', 3, '99.99', null, '{"tags":["café","green","red"]}'],
        ]);
        $this->insert('shop_orders', ['id', 'person_id', 'item', 'price', 'cost'], [
            [1, 1, 'Rod', 50, 20],
            [2, 1, 'Reel', 30, 30],
            [3, 2, 'Net', 10, 15],
            [4, 4, '50% off  bag', 5, 1],
        ]);
    }

    /**
     * @param string[] $columns
     * @param array<int, array<int, mixed>> $rows
     */
    private function insert(string $table, array $columns, array $rows): void
    {
        foreach ($rows as $row) {
            $this->db->insert($table, array_combine($columns, $row));
        }
    }

    /** Every test runs with the full table name, and again with a prefix. */
    public static function prefixes(): array
    {
        return ['no prefix' => [null], 'with a prefix' => ['shop_']];
    }

    /** The name to give the builder for a table, or a table.column. */
    private function t(string $name): string
    {
        return $this->prefix ? $name : "shop_{$name}";
    }

    private function builder(string $class = QueryBuilderHandler::class): QueryBuilderHandler
    {
        return new $class(new Connection($this->db, $this->prefix ? [Connection::PREFIX => $this->prefix] : []));
    }

    private function people(): QueryBuilderHandler
    {
        return $this->builder()->table($this->t('people'));
    }

    private function orders(): QueryBuilderHandler
    {
        return $this->builder()->table($this->t('orders'));
    }

    /** @param int[] $ids */
    private function assertIds(array $ids, QueryBuilderHandler $query, string $message = ''): void
    {
        $rows = $query->get();
        $this->assertSame('', $this->db->last_error, $message);
        $found = array_map('intval', array_column($rows, 'id'));
        sort($found);
        $this->assertSame($ids, $found, trim($message . ' ' . $query->toRawSql()));
    }

    private function assertSql(string $expected, QueryBuilderHandler $query): void
    {
        $this->assertSame($expected, $query->toRawSql());
    }
}
