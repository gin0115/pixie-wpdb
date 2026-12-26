<?php

namespace Pixie\QueryBuilder;

use wpdb;

class QueryObject
{
    protected string $sql;

    /**
     * @var wpdb
     */
    protected $dbInstance;

    /**
     * @param mixed[] $bindings
     */
    public function __construct(
        string $sql,
        protected array $bindings,
        wpdb $dbInstance,
    ) {
        $this->sql        = (string)$sql;
        $this->dbInstance = $dbInstance;
    }

    public function getSql(): string
    {
        return $this->sql;
    }

    /**
     * @return mixed[]
     */
    public function getBindings(): array
    {
        return $this->bindings;
    }

    /**
     * Get the raw/bound sql
     */
    public function getRawSql(): string
    {
        return $this->interpolateQuery($this->sql, $this->bindings);
    }

    /**
     * Uses WPDB::prepare() to interpolate the query passed.
     *
     * @param string  $query  The sql query with parameter placeholders
     * @param mixed[] $params The array of substitution parameters
     *
     * @return string The interpolated query
     */
    protected function interpolateQuery(string $query, array $params): string
    {
        // Only call this when we have valid params (avoids wpdb::prepare() incorrectly called error)
        // @phpstan-ignore-next-line — the query builder produces a dynamic (non-literal) string by design.
        $value = empty($params) ? $query : $this->dbInstance->prepare($query, $params);

        return is_string($value) ? $value : '';
    }
}
