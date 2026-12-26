<?php

declare(strict_types=1);

/**
 * Unions, sub queries used as tables, and row locks.
 *
 * @since  1.0.0
 *
 * @author Glynn Quelch <glynn.quelch@gmail.com>
 */

namespace Pixie\QueryBuilder\Concerns;

use Closure;
use Pixie\QueryBuilder\Raw;
use Pixie\QueryBuilder\QueryBuilderHandler;

use function array_intersect_key;

trait CombinesQueries
{
    /**
     * Add the rows of another query, without duplicates.
     */
    public function union(Closure|QueryBuilderHandler|Raw|string $query): static
    {
        return $this->unionHandler($query, 'UNION');
    }

    /**
     * Add the rows of another query, keeping duplicates.
     */
    public function unionAll(Closure|QueryBuilderHandler|Raw|string $query): static
    {
        return $this->unionHandler($query, 'UNION ALL');
    }

    protected function unionHandler(Closure|QueryBuilderHandler|Raw|string $query, string $type): static
    {
        $query      = $this->resolveSubQuery($query);
        $sql        = $this->subQuerySql($query);
        $statements = $query instanceof QueryBuilderHandler ? $query->getStatements() : [];

        if (isset($statements['unions'])) {
            // Older databases can not nest a union inside another.
            $sql = "SELECT * FROM ({$sql}) AS pixie_union";
        } elseif ([] !== array_intersect_key($statements, ['orderBys' => 1, 'limit' => 1, 'offset' => 1])) {
            $sql = "({$sql})";
        }

        $this->statements['unions'][] = "{$type} {$sql}";

        return $this;
    }

    /**
     * Select from the results of another query.
     */
    public function fromSub(Closure|QueryBuilderHandler|Raw|string $query, string $as): static
    {
        $this->statements['tables'] = [$this->aliasedSubQuery($query, $as)];

        return $this;
    }

    /**
     * Join the results of another query.
     *
     * @param string|Raw|Closure $key
     */
    public function joinSub(
        Closure|QueryBuilderHandler|Raw|string $query,
        string $as,
        string|Raw|Closure $key,
        ?string $operator = null,
        mixed $value = null,
        string $type = 'inner',
    ): static {
        return $this->join($this->aliasedSubQuery($query, $as), $key, $operator, $value, $type);
    }

    public function leftJoinSub(
        Closure|QueryBuilderHandler|Raw|string $query,
        string $as,
        string|Raw|Closure $key,
        ?string $operator = null,
        mixed $value = null,
    ): static {
        return $this->joinSub($query, $as, $key, $operator, $value, 'left');
    }

    public function rightJoinSub(
        Closure|QueryBuilderHandler|Raw|string $query,
        string $as,
        string|Raw|Closure $key,
        ?string $operator = null,
        mixed $value = null,
    ): static {
        return $this->joinSub($query, $as, $key, $operator, $value, 'right');
    }

    /**
     * Stop other transactions reading or changing the selected rows.
     */
    public function lockForUpdate(): static
    {
        $this->statements['lock'] = 'FOR UPDATE';

        return $this;
    }

    /**
     * Stop other transactions changing the selected rows.
     */
    public function sharedLock(): static
    {
        $this->statements['lock'] = 'LOCK IN SHARE MODE';

        return $this;
    }

    /**
     * The alias takes the table prefix, as "alias.column" is prefixed wherever it is used.
     */
    protected function aliasedSubQuery(Closure|QueryBuilderHandler|Raw|string $query, string $as): Raw
    {
        return new Raw("({$this->subQuerySql($query)}) AS {$this->addTablePrefix($as, false)}");
    }

    /**
     * Runs a closure to get its query. It can change the query it is given, or return its own.
     */
    protected function resolveSubQuery(Closure|QueryBuilderHandler|Raw|string $query): QueryBuilderHandler|Raw|string
    {
        if (!$query instanceof Closure) {
            return $query;
        }

        $builder = $this->subQueryBuilder();
        $result  = $query($builder);

        return $result instanceof QueryBuilderHandler ? $result : $builder;
    }

    protected function subQuerySql(Closure|QueryBuilderHandler|Raw|string $query): string
    {
        $query = $this->resolveSubQuery($query);

        return match (true) {
            $query instanceof QueryBuilderHandler => $query->getQuery()->getRawSql(),
            $query instanceof Raw                 => $this->adapterInstance->parseRaw($query),
            default                               => $query,
        };
    }

    /**
     * An empty builder on the same connection.
     */
    protected function subQueryBuilder(): QueryBuilderHandler
    {
        return $this->constructCurrentBuilderClass($this->connection);
    }
}
