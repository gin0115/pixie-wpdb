<?php

declare(strict_types=1);

/**
 * Tests that null is written as NULL, using a real database.
 *
 * @since 1.0.1
 * @author Glynn Quelch <glynn.quelch@gmail.com>
 */

namespace Pixie\Tests\QueryBuilderHandler;

use Pixie\Binding;
use WP_UnitTestCase;
use Pixie\QueryBuilder\Raw;
use Pixie\Tests\ShopTablesTrait;
use Pixie\Tests\SQLAssertionsTrait;

class TestNullValues extends WP_UnitTestCase
{
    use ShopTablesTrait;
    use SQLAssertionsTrait;

    /** Data with nulls in every position, its column list, value list and SET list. */
    private static function nullData(): array
    {
        return [
            'null first' => [
                ['name' => null, 'nickname' => 'Nick', 'visits' => 7],
                'name,nickname,visits',
                "NULL,'Nick',7",
                "name=NULL,nickname='Nick',visits=7",
            ],
            'null in the middle' => [
                ['nickname' => 'Nick', 'name' => null, 'visits' => 7],
                'nickname,name,visits',
                "'Nick',NULL,7",
                "nickname='Nick',name=NULL,visits=7",
            ],
            'null last' => [
                ['nickname' => 'Nick', 'visits' => 7, 'name' => null],
                'nickname,visits,name',
                "'Nick',7,NULL",
                "nickname='Nick',visits=7,name=NULL",
            ],
            'several nulls' => [
                ['name' => null, 'visits' => 0, 'seen' => null, 'options' => null, 'nickname' => "50% O'Nick", 'balance' => 2.25],
                'name,visits,seen,options,nickname,balance',
                "NULL,0,NULL,NULL,'50% O\\'Nick',2.250000",
                "name=NULL,visits=0,seen=NULL,options=NULL,nickname='50% O\\'Nick',balance=2.250000",
            ],
            'only nulls' => [
                ['name' => null, 'nickname' => null],
                'name,nickname',
                'NULL,NULL',
                'name=NULL,nickname=NULL',
            ],
        ];
    }

    /** Every set of data, without and with a table prefix. */
    public static function writes(): array
    {
        $writes = [];
        foreach (self::prefixes() as $prefixName => [$prefix]) {
            foreach (self::nullData() as $dataName => $data) {
                $writes["{$dataName}, {$prefixName}"] = [$prefix, ...$data];
            }
        }

        return $writes;
    }

    /** Every set of data, for each method which inserts. */
    public static function inserts(): array
    {
        $inserts = [];
        foreach (['insert' => 'INSERT', 'insertIgnore' => 'INSERT IGNORE', 'replace' => 'REPLACE'] as $method => $sql) {
            foreach (self::writes() as $name => $write) {
                $inserts["{$method}, {$name}"] = [$method, $sql, ...$write];
            }
        }

        return $inserts;
    }

    private function assertLastQuery(string $expected): void
    {
        $this->assertSame('', $this->db->last_error);
        $this->assertSame($expected, $this->db->last_query);
        $this->assertValidSQL($expected);
    }

    /** Checks the saved row, read without the builder. */
    private function assertRow(array $expected, int $id): void
    {
        $columns = implode(',', array_keys($expected));
        $this->assertSame(
            array_map(fn($value) => null === $value ? null : (string) $value, $expected),
            $this->db->get_row("SELECT {$columns} FROM shop_people WHERE id = {$id}", \ARRAY_A)
        );
    }

    /** @dataProvider inserts */
    public function testInsertsNull(string $method, string $sql, ?string $prefix, array $data, string $columns, string $values): void
    {
        $this->prefix = $prefix;
        $id = $this->people()->{$method}($data);

        $this->assertLastQuery("{$sql} INTO shop_people ({$columns}) VALUES ({$values})");
        $this->assertIsInt($id);
        $this->assertRow($data, $id);
    }

    /** @dataProvider inserts */
    public function testBatchInsertsNull(string $method, string $sql, ?string $prefix, array $data, string $columns, string $values): void
    {
        $this->prefix = $prefix;
        $ids = $this->people()->{$method}([$data, ['name' => 'Eve', 'nickname' => null], $data]);

        $this->assertLastQuery("{$sql} INTO shop_people ({$columns}) VALUES ({$values})");
        $this->assertCount(3, $ids);
        $this->assertRow($data, $ids[0]);
        $this->assertRow(['name' => 'Eve', 'nickname' => null], $ids[1]);
        $this->assertRow($data, $ids[2]);
    }

    /** @dataProvider writes */
    public function testReplacesAnExistingRowWithNull(?string $prefix, array $data, string $columns, string $values): void
    {
        $this->prefix = $prefix;
        $this->people()->replace(['id' => 2] + $data);

        $this->assertLastQuery("REPLACE INTO shop_people (id,{$columns}) VALUES (2,{$values})");
        $this->assertRow($data, 2);
        $this->assertSame(4, $this->people()->count());
    }

    /** @dataProvider writes */
    public function testUpdatesToNull(?string $prefix, array $data, string $columns, string $values, string $set): void
    {
        $this->prefix = $prefix;

        $this->assertSame(1, $this->people()->where('id', 2)->where('name', 'Bob')->update($data));
        $this->assertLastQuery("UPDATE shop_people SET {$set} WHERE id = 2 AND name = 'Bob'");
        $this->assertRow($data, 2);
        $this->assertRow(['name' => 'Ann', 'nickname' => 'Ann', 'visits' => 5], 1);
    }

    /** @dataProvider writes */
    public function testUpdateOrInsertUpdatesToNull(?string $prefix, array $data, string $columns, string $values, string $set): void
    {
        $this->prefix = $prefix;

        $this->assertSame(1, $this->people()->updateOrInsert(['name' => 'Bob'], $data));
        $this->assertLastQuery("UPDATE shop_people SET {$set} WHERE name = 'Bob'");
        $this->assertRow($data, 2);
        $this->assertSame(4, $this->people()->count());
    }

    /** @dataProvider writes */
    public function testUpdateOrInsertInsertsNull(?string $prefix, array $data, string $columns, string $values): void
    {
        $this->prefix = $prefix;
        $id = $this->people()->updateOrInsert(['name' => 'Nobody'], $data);

        $this->assertLastQuery("INSERT INTO shop_people ({$columns}) VALUES ({$values})");
        $this->assertIsInt($id);
        $this->assertRow($data, $id);
    }

    /** @dataProvider writes */
    public function testOnDuplicateKeyUpdatesToNull(?string $prefix, array $data, string $columns, string $values, string $set): void
    {
        $this->prefix = $prefix;
        $this->people()->onDuplicateKeyUpdate($data)->insert(['id' => 2, 'seen' => null, 'name' => 'Zed']);

        $this->assertLastQuery(
            "INSERT INTO shop_people (id,seen,name) VALUES (2,NULL,'Zed') ON DUPLICATE KEY UPDATE {$set}"
        );
        $this->assertRow($data, 2);
        $this->assertSame(4, $this->people()->count());
    }

    /** @dataProvider prefixes */
    public function testNullBesideRawAndBinding(?string $prefix): void
    {
        $this->prefix = $prefix;
        $data = ['name' => new Raw('UPPER(%s)', ['x']), 'nickname' => null, 'visits' => Binding::asInt('9'), 'seen' => null];
        $saved = ['name' => 'X', 'nickname' => null, 'visits' => 9, 'seen' => null];

        $id = $this->people()->insert($data);
        $this->assertLastQuery("INSERT INTO shop_people (name,nickname,visits,seen) VALUES (UPPER('x'),NULL,9,NULL)");
        $this->assertRow($saved, $id);

        $this->people()->where('id', 2)->update($data);
        $this->assertLastQuery("UPDATE shop_people SET name=UPPER('x'),nickname=NULL,visits=9,seen=NULL WHERE id = 2");
        $this->assertRow($saved, 2);
    }

    /** Only the values with a placeholder are bound. */
    public function testNullIsNotBound(): void
    {
        $data = ['name' => null, 'nickname' => 'Nick', 'seen' => null, 'visits' => 7];
        foreach (['insert', 'insertIgnore', 'replace', 'update'] as $type) {
            $this->assertSame(['Nick', 7], $this->people()->getQuery($type, $data)->getBindings(), $type);
        }
    }
}
