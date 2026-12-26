<?php

declare(strict_types=1);

/**
 * Counters, inserting from a query and emptying a table.
 *
 * @since  1.0.0
 *
 * @author Glynn Quelch <glynn.quelch@gmail.com>
 */

namespace Pixie\QueryBuilder\Concerns;

use Closure;
use Pixie\Exception;
use Pixie\QueryBuilder\Raw;
use Pixie\QueryBuilder\QueryBuilderHandler;

use function array_key_last;
use function count;
use function implode;
use function is_finite;
use function is_string;
use function microtime;

trait ChangesRows
{
    /**
     * Add to a column in every matching row.
     *
     * @param array<string, mixed> $extra Other columns to update at the same time.
     *
     * @return int|null number of rows effected, null for none
     */
    public function increment(string $column, int|float $amount = 1, array $extra = []): ?int
    {
        return $this->changeBy($column, '+', $amount, $extra);
    }

    /**
     * Take from a column in every matching row.
     *
     * @param array<string, mixed> $extra Other columns to update at the same time.
     *
     * @return int|null number of rows effected, null for none
     */
    public function decrement(string $column, int|float $amount = 1, array $extra = []): ?int
    {
        return $this->changeBy($column, '-', $amount, $extra);
    }

    /**
     * @param array<string, mixed> $extra
     */
    protected function changeBy(string $column, string $sign, int|float $amount, array $extra): ?int
    {
        if (!is_finite((float) $amount)) {
            throw new Exception('The amount must be a finite number.', 1);
        }

        $column = $this->columnSql($column);

        return $this->update([$column => new Raw("{$column} {$sign} {$amount}")] + $extra);
    }

    /**
     * Insert the results of another query.
     *
     * @param array<int, string> $columns The columns to fill, in the order they are selected.
     *
     * @return mixed number of rows inserted or shortcircuited response
     */
    public function insertUsing(array $columns, Closure|QueryBuilderHandler|Raw|string $query): mixed
    {
        if (0 === count($columns)) {
            throw new Exception('No columns given.', 4);
        }

        $table = $this->singleTable();
        $sql   = "INSERT INTO {$table} (" . implode(', ', $columns) . ") {$this->subQuerySql($query)}";

        $eventResult = $this->fireEvents('before-insert');
        if (null !== $eventResult) {
            return $eventResult;
        }

        $start = microtime(true);
        $this->dbInstance()->query($sql); // @phpstan-ignore-line the query is built above.
        $this->handleQueryError($sql);
        $inserted = (int) $this->dbInstance()->rows_affected;
        $this->fireEvents('after-insert', $inserted, microtime(true) - $start);

        return $inserted;
    }

    /**
     * Remove every row and reset the auto increment. Can not be rolled back, and fires no events.
     */
    public function truncate(): bool
    {
        $sql    = "TRUNCATE TABLE {$this->singleTable()}";
        $result = $this->dbInstance()->query($sql); // @phpstan-ignore-line the query is built above.
        $this->handleQueryError($sql);

        return false !== $result;
    }

    /**
     * The name of the only table in the query.
     */
    protected function singleTable(): string
    {
        $tables = $this->statements['tables'] ?? [];
        if (1 !== count($tables)) {
            throw new Exception('A single table must be specified.', 3);
        }

        // An aliased table is held as name => alias.
        $key = array_key_last($tables);

        return is_string($key) ? $key : (string) $tables[$key];
    }
}
