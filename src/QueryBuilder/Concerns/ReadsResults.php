<?php

declare(strict_types=1);

/**
 * Reading single values, large results and pages.
 *
 * @since  1.0.0
 *
 * @author Glynn Quelch <glynn.quelch@gmail.com>
 */

namespace Pixie\QueryBuilder\Concerns;

use Closure;
use Generator;
use Pixie\Exception;
use Pixie\QueryBuilder\Paginator;
use Pixie\QueryBuilder\Raw;
use Pixie\QueryBuilder\Statement\CriteriaStatement;

use function array_column;
use function array_intersect_key;
use function array_key_exists;
use function array_slice;
use function array_values;
use function count;
use function function_exists;
use function is_array;
use function is_object;
use function max;
use function min;
use function preg_match;
use function strrchr;
use function substr;
use function var_dump;

trait ReadsResults
{
    /**
     * Get one column from the first row, null if there are no rows.
     */
    public function value(string|Raw $column): mixed
    {
        $query = clone $this;
        $query->limit(min($this->statements['limit'] ?? 1, 1));

        return $query->readColumns([$column])[0][0] ?? null;
    }

    /**
     * Get one column from every row, optionally keyed by another.
     *
     * @return array<int|string, mixed>
     */
    public function pluck(string|Raw $column, string|Raw|null $key = null): array
    {
        return null === $key
            ? array_column($this->readColumns([$column]), 0)
            : array_column($this->readColumns([$column, $key]), 0, 1);
    }

    /**
     * Reads the columns by position, replacing the select unless the query already has one.
     *
     * @param array<int, string|Raw> $columns
     *
     * @return array<int, array<int, mixed>>
     */
    protected function readColumns(array $columns): array
    {
        $query            = clone $this;
        $query->fetchMode = \ARRAY_A;

        $keepSelect = null !== $this->sqlStatement || isset($this->statements['selects']) || isset($this->statements['unions']);
        foreach ($columns as $column) {
            $keepSelect = $keepSelect && !$column instanceof Raw && !$this->jsonHandler->isJsonSelector($column);
        }

        $names = $selects = [];
        foreach ($columns as $index => $column) {
            if ($keepSelect) {
                $names[$index] = $this->unqualified((string) $column);
                continue;
            }

            $sql             = $this->columnSql($column);
            $aliased         = 1 === preg_match('/\sAS\s+[`"\']?(\w+)[`"\']?\s*$/i', $sql, $matches);
            $names[$index]   = $aliased ? $matches[1] : "pixie_{$index}";
            $selects[$index] = $aliased ? $sql : "{$sql} AS pixie_{$index}";
        }

        if (!$keepSelect) {
            $query->statements['selects'] = $selects;
        }

        $rows = [];
        foreach ($query->get() ?? [] as $row) {
            $values = [];
            foreach ($names as $index => $name) {
                if (!is_array($row) || !array_key_exists($name, $row)) {
                    throw new Exception("The column {$name} has not been selected in the query.", 1);
                }
                $values[$index] = $row[$name];
            }
            $rows[] = $values;
        }

        return $rows;
    }

    /**
     * Whether the query finds any rows.
     */
    public function exists(): bool
    {
        $query            = clone $this;
        $query->fetchMode = \ARRAY_A;
        unset($query->statements['orderBys']);

        if (!$this->selectShapesRows()) {
            $query->statements['selects'] = ['1 AS pixie_exists'];
        }

        return [] !== ($query->limit(min($this->statements['limit'] ?? 1, 1))->get() ?? []);
    }

    /**
     * Whether the query finds no rows.
     */
    public function doesntExist(): bool
    {
        return !$this->exists();
    }

    /**
     * Whether the select decides which rows come back, so can not be swapped for another.
     */
    protected function selectShapesRows(): bool
    {
        return [] !== array_intersect_key(
            $this->statements,
            ['groupBys' => 1, 'havings' => 1, 'distinct' => 1, 'unions' => 1]
        );
    }

    /**
     * Pass the rows to a callback a page at a time. Return false from it to stop.
     *
     * The query must have an order, else rows could be missed or repeated.
     * Use chunkById() if the callback changes the rows being read.
     *
     * @param Closure(array<int|string, mixed>, int):mixed $callback Given the rows and the page number.
     *
     * @return bool False if the callback stopped it.
     */
    public function chunk(int $count, Closure $callback): bool
    {
        return $this->eachPage($this->pages($count), $callback);
    }

    /**
     * Pass the rows to a callback a page at a time, starting each page after the last id.
     *
     * Safe to use when the callback updates or deletes the rows. Replaces any order.
     *
     * @param Closure(array<int|string, mixed>, int):mixed $callback Given the rows and the page number.
     * @param string                                       $column   A unique column.
     * @param string|null                                  $alias    The name of the column in the results, if different.
     *
     * @return bool False if the callback stopped it.
     */
    public function chunkById(int $count, Closure $callback, string $column = 'id', ?string $alias = null): bool
    {
        return $this->eachPage($this->pagesById($count, $column, $alias), $callback);
    }

    /**
     * @param Generator<int, array<int, mixed>>            $pages
     * @param Closure(array<int|string, mixed>, int):mixed $callback
     */
    protected function eachPage(Generator $pages, Closure $callback): bool
    {
        foreach ($pages as $index => $rows) {
            if (false === $callback($this->castRows($rows), $index + 1)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Pass every row to a callback, reading a page at a time. Return false from it to stop.
     *
     * @param Closure(mixed, int):mixed $callback Given the row and its position.
     *
     * @return bool False if the callback stopped it.
     */
    public function each(Closure $callback, int $count = 1000): bool
    {
        foreach ($this->lazy($count) as $index => $row) {
            if (false === $callback($row, $index)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Loop over every row, reading a page at a time so they are never all in memory.
     *
     * @return Generator<int, mixed>
     */
    public function lazy(int $count = 1000): Generator
    {
        return $this->eachRow($this->pages($count));
    }

    /**
     * Loop over every row with a single query, creating each model only as it is reached.
     *
     * WPDB still holds all of the rows, use lazy() for results too large for memory.
     *
     * @return Generator<int, mixed>
     */
    public function cursor(): Generator
    {
        return $this->eachRow((function (): Generator {
            yield $this->fetchObjects();
        })());
    }

    /**
     * @param Generator<int, array<int, mixed>> $pages
     *
     * @return Generator<int, mixed>
     */
    protected function eachRow(Generator $pages): Generator
    {
        $index = 0;
        foreach ($pages as $rows) {
            foreach ($rows as $row) {
                yield $index++ => $this->castRow($row);
            }
        }
    }

    /**
     * @return Generator<int, array<int, mixed>>
     */
    protected function pages(int $size): Generator
    {
        $this->assertPageable($size);
        if (!isset($this->statements['orderBys'])) {
            throw new Exception('An orderBy() is needed to read results a page at a time.', 1);
        }

        return $this->readPages($size);
    }

    /**
     * @return Generator<int, array<int, mixed>>
     */
    protected function readPages(int $size): Generator
    {
        $offset = $this->statements['offset'] ?? 0;
        $left   = $this->statements['limit'] ?? PHP_INT_MAX;

        do {
            $take = min($size, $left);
            $rows = $take > 0 ? (clone $this)->limit($take)->offset($offset)->fetchObjects() : [];
            if ([] !== $rows) {
                yield $rows;
            }
            $offset += $take;
            $left   -= $take;
        } while ([] !== $rows && count($rows) === $take);
    }

    /**
     * @return Generator<int, array<int, mixed>>
     */
    protected function pagesById(int $size, string $column, ?string $alias): Generator
    {
        $this->assertPageable($size);

        return $this->readPagesById($size, $column, $alias ?? $this->unqualified($column));
    }

    /**
     * @return Generator<int, array<int, mixed>>
     */
    protected function readPagesById(int $size, string $column, string $name): Generator
    {
        $left  = $this->statements['limit'] ?? PHP_INT_MAX;
        $query = (clone $this)->groupWheres()->reorder($column);
        $last  = null;

        do {
            $take = min($size, $left);
            $page = clone $query;
            if (null !== $last) {
                unset($page->statements['offset']);
                $page->where($column, '>', $last);
            }

            $rows = $take > 0 ? $page->limit($take)->fetchObjects() : [];
            if ([] === $rows) {
                return;
            }

            $previous = $last;
            $final    = $rows[count($rows) - 1];
            $last     = is_object($final) ? ($final->{$name} ?? null) : null;
            if (null === $last || $last === $previous) {
                throw new Exception("chunkById() needs {$name} to be selected and unique.", 1);
            }

            yield $rows;
            $left -= $take;
        } while (count($rows) === $take);
    }

    protected function assertPageable(int $size): void
    {
        if ($size < 1) {
            throw new Exception('The page size must be at least 1.', 1);
        }
        if (null !== $this->sqlStatement) {
            throw new Exception('A query written with query() can not be split into pages.', 1);
        }
    }

    /**
     * Puts brackets around the current conditions, so another can be added without an OR changing its meaning.
     */
    protected function groupWheres(): static
    {
        if (count($this->statements['wheres'] ?? []) > 1) {
            [$sql, $bindings]           = $this->adapterInstance->buildCriteria($this->statements['wheres']);
            $sql                        = $this->adapterInstance->interpolateQuery("({$sql})", $bindings);
            $this->statements['wheres'] = [new CriteriaStatement($sql, null, null, 'AND')];
        }

        return $this;
    }

    /**
     * Runs the query with every row as a plain object.
     *
     * @return array<int, mixed>
     */
    protected function fetchObjects(): array
    {
        $query            = clone $this;
        $query->fetchMode = \OBJECT;
        $rows             = $query->get();

        return is_array($rows) ? array_values($rows) : [];
    }

    /**
     * Converts plain objects to the current fetch mode.
     *
     * @param array<int, mixed> $rows
     *
     * @return array<int|string, mixed>
     */
    protected function castRows(array $rows): array
    {
        if (\OBJECT_K !== $this->getFetchMode()) {
            return array_map($this->castRow(...), $rows);
        }

        $keyed = [];
        foreach ($rows as $row) {
            $keyed[array_values((array) $row)[0] ?? ''] ??= $row;
        }

        return $keyed;
    }

    protected function castRow(mixed $row): mixed
    {
        return match (true) {
            !is_object($row)                    => $row,
            \ARRAY_A === $this->getFetchMode()  => (array) $row,
            \ARRAY_N === $this->getFetchMode()  => array_values((array) $row),
            $this->useHydrator()                => $this->getHydrator()->from($row),
            default                             => $row,
        };
    }

    /**
     * Set the limit and offset for a page, the first page is 1.
     */
    public function forPage(int $page, int $perPage = 15): static
    {
        return $this->limit($perPage)->offset(max(0, $page - 1) * $perPage);
    }

    /**
     * Get a page of results, along with the total number of rows.
     */
    public function paginate(int $perPage = 15, int $page = 1): Paginator
    {
        $this->assertPageable($perPage);
        $page  = max(1, $page);
        $total = $this->countAllRows();
        $items = $total > 0 ? (clone $this)->forPage($page, $perPage)->get() ?? [] : [];

        return new Paginator($items, $perPage, $page, $page * $perPage < $total, $total);
    }

    /**
     * Get a page of results without counting them all, only whether there are more.
     */
    public function simplePaginate(int $perPage = 15, int $page = 1): Paginator
    {
        $this->assertPageable($perPage);
        $page  = max(1, $page);
        $items = (clone $this)->forPage($page, $perPage)->limit($perPage + 1)->get() ?? [];

        return new Paginator(array_slice($items, 0, $perPage, true), $perPage, $page, count($items) > $perPage);
    }

    /**
     * Counts every row, ignoring any limit.
     */
    protected function countAllRows(): int
    {
        $query            = clone $this;
        $query->fetchMode = \OBJECT;
        unset(
            $query->statements['orderBys'],
            $query->statements['limit'],
            $query->statements['offset'],
            $query->statements['lock']
        );

        // A sub query is needed if the select decides the rows, else it could fail on columns with the same name.
        return $this->selectShapesRows() ? $query->count() : (int) $query->value(new Raw('COUNT(*)'));
    }

    /**
     * Get the SQL with its placeholders.
     */
    public function toSql(): string
    {
        return $this->getQuery()->getSql();
    }

    /**
     * Get the SQL as it will be run, with its values.
     */
    public function toRawSql(): string
    {
        return $this->dbInstance()->remove_placeholder_escape($this->getQuery()->getRawSql());
    }

    /**
     * Print the SQL and carry on.
     */
    public function dump(): static
    {
        $sql = $this->toRawSql();
        function_exists('dump') ? \dump($sql) : var_dump($sql);

        return $this;
    }

    /**
     * Print the SQL and stop.
     */
    public function dd(): never
    {
        $this->dump();
        exit(1);
    }

    /**
     * The column name without its table.
     */
    protected function unqualified(string $column): string
    {
        $name = strrchr($column, '.');

        return false === $name ? $column : substr($name, 1);
    }
}
