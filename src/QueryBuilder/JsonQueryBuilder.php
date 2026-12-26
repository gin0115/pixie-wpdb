<?php

namespace Pixie\QueryBuilder;

use Pixie\JSON\JsonExpressionFactory;

use function implode;

class JsonQueryBuilder extends QueryBuilderHandler
{
    /**
     * Access the JSON expression factory for composing JSON modification
     * expressions (JSON_SET, JSON_INSERT, JSON_MERGE_*, etc.) — Phase 2 (#28).
     *
     * Example: $qb->table('t')->update(['data' => $qb->jsonExpression()->set('data', ['a','b'], 1)]);
     */
    public function jsonExpression(): JsonExpressionFactory
    {
        return $this->jsonHandler->jsonExpressionFactory();
    }

    /**
     * @param  string|Raw          $column   The database column which holds the JSON value
     * @param  string|Raw|string[] $nodes    The json key/index to search
     * @param  string|mixed|null   $operator Can be used as value, if 3rd arg not passed
     */
    public function whereJson(string|Raw $column, string|Raw|array $nodes, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 3 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereJsonHandler($column, $nodes, $operator, $value, 'AND');
    }

    /**
     * @param  string|Raw          $column   The database column which holds the JSON value
     * @param  string|Raw|string[] $nodes    The json key/index to search
     * @param  string|mixed|null   $operator Can be used as value, if 3rd arg not passed
     */
    public function whereNotJson(string|Raw $column, string|Raw|array $nodes, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 3 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereJsonHandler($column, $nodes, $operator, $value, 'AND NOT');
    }

    /**
     * @param  string|Raw          $column   The database column which holds the JSON value
     * @param  string|Raw|string[] $nodes    The json key/index to search
     * @param  string|mixed|null   $operator Can be used as value, if 3rd arg not passed
     */
    public function orWhereJson(string|Raw $column, string|Raw|array $nodes, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 3 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereJsonHandler($column, $nodes, $operator, $value, 'OR');
    }

    /**
     * @param  string|Raw          $column   The database column which holds the JSON value
     * @param  string|Raw|string[] $nodes    The json key/index to search
     * @param  string|mixed|null   $operator Can be used as value, if 3rd arg not passed
     */
    public function orWhereNotJson(string|Raw $column, string|Raw|array $nodes, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 3 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereJsonHandler($column, $nodes, $operator, $value, 'OR NOT');
    }

    /**
     * @param  string|Raw          $column The database column which holds the JSON value
     * @param  string|Raw|string[] $nodes  The json key/index to search
     * @param  mixed[]             $values
     */
    public function whereInJson(string|Raw $column, string|Raw|array $nodes, array $values): static
    {
        return $this->whereJsonHandler($column, $nodes, 'IN', $values, 'AND');
    }

    /**
     * @param  string|Raw          $column The database column which holds the JSON value
     * @param  string|Raw|string[] $nodes  The json key/index to search
     * @param  mixed[]             $values
     */
    public function whereNotInJson(string|Raw $column, string|Raw|array $nodes, array $values): static
    {
        return $this->whereJsonHandler($column, $nodes, 'NOT IN', $values, 'AND');
    }

    /**
     * @param  string|Raw          $column The database column which holds the JSON value
     * @param  string|Raw|string[] $nodes  The json key/index to search
     * @param  mixed[]             $values
     */
    public function orWhereInJson(string|Raw $column, string|Raw|array $nodes, array $values): static
    {
        return $this->whereJsonHandler($column, $nodes, 'IN', $values, 'OR');
    }

    /**
     * @param  string|Raw          $column The database column which holds the JSON value
     * @param  string|Raw|string[] $nodes  The json key/index to search
     * @param  mixed[]             $values
     */
    public function orWhereNotInJson(string|Raw $column, string|Raw|array $nodes, array $values): static
    {
        return $this->whereJsonHandler($column, $nodes, 'NOT IN', $values, 'OR');
    }

    /**
     * @param string|Raw|string[] $nodes     The json key/index to search
     */
    public function whereBetweenJson(string|Raw $column, string|Raw|array $nodes, mixed $valueFrom, mixed $valueTo): static
    {
        return $this->whereJsonHandler($column, $nodes, 'BETWEEN', [$valueFrom, $valueTo], 'AND');
    }

    /**
     * @param string|Raw|string[] $nodes     The json key/index to search
     */
    public function orWhereBetweenJson(string|Raw $column, string|Raw|array $nodes, mixed $valueFrom, mixed $valueTo): static
    {
        return $this->whereJsonHandler($column, $nodes, 'BETWEEN', [$valueFrom, $valueTo], 'OR');
    }

    /**
     * @param  string|Raw          $column   The database column which holds the JSON value
     * @param  string|Raw|string[] $nodes    The json key/index to search
     * @param  string|mixed|null   $operator Can be used as value, if 3rd arg not passed
     */
    public function whereDayJson(string|Raw $column, string|Raw|array $nodes, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 3 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereFunctionCallJsonHandler($column, $nodes, 'DAY', $operator, $value);
    }

    /**
     * @param  string|Raw          $column   The database column which holds the JSON value
     * @param  string|Raw|string[] $nodes    The json key/index to search
     * @param  string|mixed|null   $operator Can be used as value, if 3rd arg not passed
     */
    public function whereMonthJson(string|Raw $column, string|Raw|array $nodes, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 3 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereFunctionCallJsonHandler($column, $nodes, 'MONTH', $operator, $value);
    }

    /**
     * @param  string|Raw          $column   The database column which holds the JSON value
     * @param  string|Raw|string[] $nodes    The json key/index to search
     * @param  string|mixed|null   $operator Can be used as value, if 3rd arg not passed
     */
    public function whereYearJson(string|Raw $column, string|Raw|array $nodes, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 3 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereFunctionCallJsonHandler($column, $nodes, 'YEAR', $operator, $value);
    }

    /**
     * @param  string|Raw          $column   The database column which holds the JSON value
     * @param  string|Raw|string[] $nodes    The json key/index to search
     * @param  string|mixed|null   $operator Can be used as value, if 3rd arg not passed
     */
    public function whereDateJson(string|Raw $column, string|Raw|array $nodes, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 3 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereFunctionCallJsonHandler($column, $nodes, 'DATE', $operator, $value);
    }

    /**
     * Maps a function call for a JSON where condition
     *
     * @param  string|Raw|string[] $nodes
     * @param  string|mixed|null   $operator Can be used as value, if 3rd arg not passed
     */
    protected function whereFunctionCallJsonHandler(string|Raw $column, string|Raw|array $nodes, string $function, mixed $operator, mixed $value): static
    {
        // Handle potential raw values.
        if ($column instanceof Raw) {
            $column = $this->adapterInstance->parseRaw($column);
        }
        if ($nodes instanceof Raw) {
            $nodes = $this->adapterInstance->parseRaw($nodes);
        }

        return $this->whereFunctionCallHandler(
            $this->jsonHandler->jsonExpressionFactory()->extractAndUnquote($column, $nodes),
            $function,
            $operator,
            $value
        );
    }

    /**
     * @param  string|Raw          $column   The database column which holds the JSON value
     * @param  string|Raw|string[] $nodes    The json key/index to search
     * @param  string|mixed|null   $operator Can be used as value, if 3rd arg not passed
     */
    protected function whereJsonHandler(string|Raw $column, string|Raw|array $nodes, mixed $operator = null, mixed $value = null, string $joiner = 'AND'): static
    {
        // Handle potential raw values.
        if ($column instanceof Raw) {
            $column = $this->adapterInstance->parseRaw($column);
        }
        if ($nodes instanceof Raw) {
            $nodes = $this->adapterInstance->parseRaw($nodes);
        }

        return $this->whereHandler(
            $this->jsonHandler->jsonExpressionFactory()->extractAndUnquote($column, $nodes),
            $operator,
            $value,
            $joiner
        );
    }

    /**
     * @param string|array<int|string, string>|Raw $table
     * @param string|Raw|string[]|null $leftNodes   The json key/index to search
     * @param string|Raw|string[]|null $rightNodes
     */
    public function joinJson(
        string|array|Raw $table,
        string|Raw $leftColumn,
        string|Raw|array|null $leftNodes,
        string $operator,
        string|Raw $rightColumn,
        string|Raw|array|null $rightNodes,
        string $type = 'inner'
    ): static {
        // Convert key if json
        if (null !== $rightNodes) {
            $rightColumn = $this->jsonHandler->jsonExpressionFactory()->extractAndUnquote($rightColumn, $rightNodes);
        }

        // Convert key if json
        if (null !== $leftNodes) {
            $leftColumn = $this->jsonHandler->jsonExpressionFactory()->extractAndUnquote($leftColumn, $leftNodes);
        }

        return $this->join($table, $leftColumn, $operator, $rightColumn, $type);
    }

    /**
     * @param string|array<int|string, string>|Raw $table
     * @param string|Raw|string[]|null $leftNodes   The json key/index to search
     * @param string|Raw|string[]|null $rightNodes
     */
    public function leftJoinJson(
        string|array|Raw $table,
        string|Raw $leftColumn,
        string|Raw|array|null $leftNodes,
        string $operator,
        string|Raw $rightColumn,
        string|Raw|array|null $rightNodes
    ): static {
        return $this->joinJson(
            $table,
            $leftColumn,
            $leftNodes,
            $operator,
            $rightColumn,
            $rightNodes,
            'left'
        );
    }

    /**
     * @param string|array<int|string, string>|Raw $table
     * @param string|Raw|string[]|null $leftNodes   The json key/index to search
     * @param string|Raw|string[]|null $rightNodes
     */
    public function rightJoinJson(
        string|array|Raw $table,
        string|Raw $leftColumn,
        string|Raw|array|null $leftNodes,
        string $operator,
        string|Raw $rightColumn,
        string|Raw|array|null $rightNodes
    ): static {
        return $this->joinJson(
            $table,
            $leftColumn,
            $leftNodes,
            $operator,
            $rightColumn,
            $rightNodes,
            'right'
        );
    }

    /**
     * @param string|array<int|string, string>|Raw $table
     * @param string|Raw|string[]|null $leftNodes   The json key/index to search
     * @param string|Raw|string[]|null $rightNodes
     */
    public function outerJoinJson(
        string|array|Raw $table,
        string|Raw $leftColumn,
        string|Raw|array|null $leftNodes,
        string $operator,
        string|Raw $rightColumn,
        string|Raw|array|null $rightNodes
    ): static {
        return $this->joinJson(
            $table,
            $leftColumn,
            $leftNodes,
            $operator,
            $rightColumn,
            $rightNodes,
            'FULL OUTER'
        );
    }

    /**
     * @param string|array<int|string, string>|Raw $table
     * @param string|Raw|string[]|null $leftNodes   The json key/index to search
     * @param string|Raw|string[]|null $rightNodes
     */
    public function crossJoinJson(
        string|array|Raw $table,
        string|Raw $leftColumn,
        string|Raw|array|null $leftNodes,
        string $operator,
        string|Raw $rightColumn,
        string|Raw|array|null $rightNodes
    ): static {
        return $this->joinJson(
            $table,
            $leftColumn,
            $leftNodes,
            $operator,
            $rightColumn,
            $rightNodes,
            'cross'
        );
    }

    // JSON

    /**
     * @param  string|Raw          $column The database column which holds the JSON value
     * @param  string|Raw|string[] $nodes  The json key/index to search
     * @param  string|null         $alias  The alias used to define the value in results, if not defined will use json_{$nodes}
     */
    public function selectJson(string|Raw $column, string|Raw|array $nodes, ?string $alias = null): static
    {
        // Handle potential raw values.
        if ($column instanceof Raw) {
            $column = $this->adapterInstance->parseRaw($column);
        }
        if ($nodes instanceof Raw) {
            $nodes = $this->adapterInstance->parseRaw($nodes);
        }

        // If deeply nested jsonKey.
        if (is_array($nodes)) {
            $nodes = implode('.', $nodes);
        }

        // Add any possible prefixes to the key
        $column = $this->addTablePrefix($column, true);

        $alias = null === $alias ? "json_{$nodes}" : $alias;

        return $this->select(new Raw("JSON_UNQUOTE(JSON_EXTRACT({$column}, \"$.{$nodes}\")) as {$alias}"));
    }
}
