<?php

declare(strict_types=1);

/**
 * WHERE, HAVING and ORDER BY conditions.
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

use function count;
use function func_num_args;
use function implode;
use function is_array;
use function json_encode;
use function sprintf;

trait FiltersRows
{
    /**
     * Compare one column to another.
     *
     * @param string|Raw|array<int, array<int, string|Raw>> $first    A column, or a list of [first, second] or [first, operator, second].
     * @param string|Raw|null                               $operator Can be used as the second column, if 3rd arg not passed
     */
    public function whereColumn(string|Raw|array $first, string|Raw|null $operator = null, string|Raw|null $second = null): static
    {
        return $this->whereColumnHandler($first, $operator, $second, 'AND');
    }

    /**
     * @param string|Raw|array<int, array<int, string|Raw>> $first
     */
    public function orWhereColumn(string|Raw|array $first, string|Raw|null $operator = null, string|Raw|null $second = null): static
    {
        return $this->whereColumnHandler($first, $operator, $second, 'OR');
    }

    /**
     * @param string|Raw|array<int, array<int, string|Raw>> $first
     */
    protected function whereColumnHandler(
        string|Raw|array $first,
        string|Raw|null $operator,
        string|Raw|null $second,
        string $joiner,
    ): static {
        if (is_array($first)) {
            return $this->whereHandler(static function (QueryBuilderHandler $query) use ($first): void {
                foreach ($first as $columns) {
                    $query->whereColumn(...$columns);
                }
            }, null, null, $joiner);
        }

        if (null === $second) {
            [$operator, $second] = ['=', $operator];
        }

        if (null === $second) {
            throw new Exception('whereColumn() needs two columns to compare.', 1);
        }

        return $this->whereHandler($first, (string) $operator, new Raw($this->columnSql($second)), $joiner);
    }

    /**
     * Keep rows where the sub query finds something.
     */
    public function whereExists(Closure|QueryBuilderHandler|Raw|string $query): static
    {
        return $this->whereExistsHandler($query, 'EXISTS', 'AND');
    }

    public function orWhereExists(Closure|QueryBuilderHandler|Raw|string $query): static
    {
        return $this->whereExistsHandler($query, 'EXISTS', 'OR');
    }

    public function whereNotExists(Closure|QueryBuilderHandler|Raw|string $query): static
    {
        return $this->whereExistsHandler($query, 'NOT EXISTS', 'AND');
    }

    public function orWhereNotExists(Closure|QueryBuilderHandler|Raw|string $query): static
    {
        return $this->whereExistsHandler($query, 'NOT EXISTS', 'OR');
    }

    protected function whereExistsHandler(Closure|QueryBuilderHandler|Raw|string $query, string $type, string $joiner): static
    {
        return $this->whereHandler(new Raw("{$type} ({$this->subQuerySql($query)})"), null, null, $joiner);
    }

    public function whereNotBetween(string|Raw $key, mixed $valueFrom, mixed $valueTo): static
    {
        return $this->whereHandler($key, 'NOT BETWEEN', [$valueFrom, $valueTo]);
    }

    public function orWhereNotBetween(string|Raw $key, mixed $valueFrom, mixed $valueTo): static
    {
        return $this->whereHandler($key, 'NOT BETWEEN', [$valueFrom, $valueTo], 'OR');
    }

    /**
     * Match a pattern, where % is any text and _ is any single character.
     */
    public function whereLike(string|Raw $key, string $value, bool $caseSensitive = false): static
    {
        return $this->whereHandler($key, $caseSensitive ? 'LIKE BINARY' : 'LIKE', $value);
    }

    public function orWhereLike(string|Raw $key, string $value, bool $caseSensitive = false): static
    {
        return $this->whereHandler($key, $caseSensitive ? 'LIKE BINARY' : 'LIKE', $value, 'OR');
    }

    public function whereNotLike(string|Raw $key, string $value, bool $caseSensitive = false): static
    {
        return $this->whereHandler($key, $caseSensitive ? 'NOT LIKE BINARY' : 'NOT LIKE', $value);
    }

    public function orWhereNotLike(string|Raw $key, string $value, bool $caseSensitive = false): static
    {
        return $this->whereHandler($key, $caseSensitive ? 'NOT LIKE BINARY' : 'NOT LIKE', $value, 'OR');
    }

    /**
     * Keep rows where at least one of the columns matches.
     *
     * @param array<int, string|Raw> $columns
     * @param mixed                  $operator Can be used as value, if 3rd arg not passed
     */
    public function whereAny(array $columns, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 2 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereEachColumn($columns, $operator, $value, 'OR', 'AND');
    }

    /**
     * @param array<int, string|Raw> $columns
     * @param mixed                  $operator Can be used as value, if 3rd arg not passed
     */
    public function orWhereAny(array $columns, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 2 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereEachColumn($columns, $operator, $value, 'OR', 'OR');
    }

    /**
     * Keep rows where every one of the columns matches.
     *
     * @param array<int, string|Raw> $columns
     * @param mixed                  $operator Can be used as value, if 3rd arg not passed
     */
    public function whereAll(array $columns, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 2 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereEachColumn($columns, $operator, $value, 'AND', 'AND');
    }

    /**
     * @param array<int, string|Raw> $columns
     * @param mixed                  $operator Can be used as value, if 3rd arg not passed
     */
    public function orWhereAll(array $columns, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 2 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereEachColumn($columns, $operator, $value, 'AND', 'OR');
    }

    /**
     * @param array<int, string|Raw> $columns
     */
    protected function whereEachColumn(array $columns, mixed $operator, mixed $value, string $inner, string $joiner): static
    {
        if (0 === count($columns)) {
            throw new Exception('At least one column is needed.', 1);
        }

        return $this->whereHandler(static function (QueryBuilderHandler $query) use ($columns, $operator, $value, $inner): void {
            foreach ($columns as $column) {
                'OR' === $inner
                    ? $query->orWhere($column, $operator, $value)
                    : $query->where($column, $operator, $value);
            }
        }, null, null, $joiner);
    }

    /**
     * Search one or more columns that share a FULLTEXT index.
     *
     * @param string|Raw|array<int, string|Raw> $columns
     * @param bool                              $boolean Use boolean mode, so + - * and "" have meaning.
     */
    public function whereFullText(string|Raw|array $columns, string $search, bool $boolean = false): static
    {
        return $this->whereHandler($this->fullTextSql($columns, $search, $boolean), null, null);
    }

    /**
     * @param string|Raw|array<int, string|Raw> $columns
     */
    public function orWhereFullText(string|Raw|array $columns, string $search, bool $boolean = false): static
    {
        return $this->whereHandler($this->fullTextSql($columns, $search, $boolean), null, null, 'OR');
    }

    /**
     * @param string|Raw|array<int, string|Raw> $columns
     */
    protected function fullTextSql(string|Raw|array $columns, string $search, bool $boolean): Raw
    {
        $columns = array_map($this->columnSql(...), is_array($columns) ? $columns : [$columns]);

        return new Raw(
            sprintf(
                'MATCH (%s) AGAINST (%%s IN %s MODE)',
                implode(', ', $columns),
                $boolean ? 'BOOLEAN' : 'NATURAL LANGUAGE'
            ),
            [$search]
        );
    }

    /**
     * Compare the time part of a column.
     *
     * @param mixed $operator Can be used as value, if 3rd arg not passed
     */
    public function whereTime(string|Raw $key, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 2 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereFunctionCallHandler($key, 'TIME', $operator, $value);
    }

    /**
     * @param mixed $operator Can be used as value, if 3rd arg not passed
     */
    public function orWhereTime(string|Raw $key, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 2 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereFunctionCallHandler($key, 'TIME', $operator, $value, 'OR');
    }

    /**
     * @param mixed $operator Can be used as value, if 3rd arg not passed
     */
    public function orWhereDate(string|Raw $key, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 2 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereFunctionCallHandler($key, 'DATE', $operator, $value, 'OR');
    }

    /**
     * @param mixed $operator Can be used as value, if 3rd arg not passed
     */
    public function orWhereDay(string|Raw $key, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 2 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereFunctionCallHandler($key, 'DAY', $operator, $value, 'OR');
    }

    /**
     * @param mixed $operator Can be used as value, if 3rd arg not passed
     */
    public function orWhereMonth(string|Raw $key, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 2 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereFunctionCallHandler($key, 'MONTH', $operator, $value, 'OR');
    }

    /**
     * @param mixed $operator Can be used as value, if 3rd arg not passed
     */
    public function orWhereYear(string|Raw $key, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 2 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereFunctionCallHandler($key, 'YEAR', $operator, $value, 'OR');
    }

    /**
     * Add a condition written as SQL, with %s, %d and %f as placeholders.
     *
     * @param array<int, mixed> $bindings
     */
    public function whereRaw(string|Raw $sql, array $bindings = []): static
    {
        return $this->whereHandler($sql instanceof Raw ? $sql : new Raw($sql, $bindings), null, null);
    }

    /**
     * @param array<int, mixed> $bindings
     */
    public function orWhereRaw(string|Raw $sql, array $bindings = []): static
    {
        return $this->whereHandler($sql instanceof Raw ? $sql : new Raw($sql, $bindings), null, null, 'OR');
    }

    /**
     * Keep rows where the JSON holds the value.
     *
     * @param string|Raw $column A column, or a path such as column->options->tags
     */
    public function whereJsonContains(string|Raw $column, mixed $value): static
    {
        return $this->whereHandler($this->jsonContainsSql($column, $value), null, null);
    }

    public function orWhereJsonContains(string|Raw $column, mixed $value): static
    {
        return $this->whereHandler($this->jsonContainsSql($column, $value), null, null, 'OR');
    }

    public function whereJsonDoesntContain(string|Raw $column, mixed $value): static
    {
        return $this->whereHandler($this->jsonContainsSql($column, $value, 'NOT '), null, null);
    }

    public function orWhereJsonDoesntContain(string|Raw $column, mixed $value): static
    {
        return $this->whereHandler($this->jsonContainsSql($column, $value, 'NOT '), null, null, 'OR');
    }

    protected function jsonContainsSql(string|Raw $column, mixed $value, string $not = ''): Raw
    {
        [$column, $path] = $this->jsonColumnAndPath($column);

        return new Raw(
            "{$not}JSON_CONTAINS({$column}, %s, %s)",
            [json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $path]
        );
    }

    /**
     * Compare how many items a JSON array or object holds.
     *
     * @param string|Raw $column   A column, or a path such as column->options->tags
     * @param mixed      $operator Can be used as value, if 3rd arg not passed
     */
    public function whereJsonLength(string|Raw $column, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 2 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereHandler($this->jsonLengthSql($column), $operator, $value);
    }

    /**
     * @param mixed $operator Can be used as value, if 3rd arg not passed
     */
    public function orWhereJsonLength(string|Raw $column, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 2 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereHandler($this->jsonLengthSql($column), $operator, $value, 'OR');
    }

    protected function jsonLengthSql(string|Raw $column): Raw
    {
        [$column, $path] = $this->jsonColumnAndPath($column);

        return new Raw("JSON_LENGTH({$column}, %s)", [$path]);
    }

    /**
     * Splits column->a->b into its column and '$.a.b'.
     *
     * @return array{0: string, 1: string}
     */
    protected function jsonColumnAndPath(string|Raw $column): array
    {
        if ($column instanceof Raw || !$this->jsonHandler->isJsonSelector($column)) {
            return [$this->columnSql($column), '$'];
        }

        $selector = $this->jsonHandler->jsonSelectorHandler()->toJsonSelector($column);

        return [$this->columnSql($selector->getColumn()), '$.' . implode('.', $selector->getNodes())];
    }

    public function havingBetween(string|Raw $key, mixed $valueFrom, mixed $valueTo): static
    {
        return $this->having($key, 'BETWEEN', [$valueFrom, $valueTo]);
    }

    public function orHavingBetween(string|Raw $key, mixed $valueFrom, mixed $valueTo): static
    {
        return $this->orHaving($key, 'BETWEEN', [$valueFrom, $valueTo]);
    }

    public function havingNull(string|Raw $key): static
    {
        return $this->havingRaw($this->columnSql($key) . ' IS NULL');
    }

    public function orHavingNull(string|Raw $key): static
    {
        return $this->orHavingRaw($this->columnSql($key) . ' IS NULL');
    }

    public function havingNotNull(string|Raw $key): static
    {
        return $this->havingRaw($this->columnSql($key) . ' IS NOT NULL');
    }

    public function orHavingNotNull(string|Raw $key): static
    {
        return $this->orHavingRaw($this->columnSql($key) . ' IS NOT NULL');
    }

    /**
     * Add a HAVING condition written as SQL, with %s, %d and %f as placeholders.
     *
     * @param array<int, mixed> $bindings
     */
    public function havingRaw(string|Raw $sql, array $bindings = []): static
    {
        return $this->having($sql instanceof Raw ? $sql : new Raw($sql, $bindings), '', null);
    }

    /**
     * @param array<int, mixed> $bindings
     */
    public function orHavingRaw(string|Raw $sql, array $bindings = []): static
    {
        return $this->orHaving($sql instanceof Raw ? $sql : new Raw($sql, $bindings), '', null);
    }

    /**
     * Newest first.
     */
    public function latest(string|Raw $column = 'created_at'): static
    {
        return $this->orderBy([$column], 'DESC');
    }

    /**
     * Oldest first.
     */
    public function oldest(string|Raw $column = 'created_at'): static
    {
        return $this->orderBy([$column], 'ASC');
    }

    /**
     * @param int|null $seed The same seed gives the same order each time.
     */
    public function inRandomOrder(?int $seed = null): static
    {
        return $this->orderBy([new Raw("RAND({$seed})")]);
    }

    /**
     * Remove the current order, and optionally set a new one.
     */
    public function reorder(string|Raw|null $column = null, string $direction = 'ASC'): static
    {
        unset($this->statements['orderBys']);

        return null === $column ? $this : $this->orderBy([$column], $direction);
    }
}
