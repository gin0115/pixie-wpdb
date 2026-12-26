<?php

namespace Pixie\QueryBuilder;

use Closure;

class NestedCriteria extends QueryBuilderHandler
{
    /**
     * @param string|mixed|null $operator Can be used as value, if 3rd arg not passed
     */
    protected function whereHandler(string|Raw|Closure $key, mixed $operator = null, mixed $value = null, string $joiner = 'AND'): static
    {
        $this->statements['criteria'][] = $this->criteria($key, $operator, $value, $joiner);

        return $this;
    }

    /**
     * Sub queries need their own WHERE, not nested criteria.
     */
    protected function subQueryBuilder(): QueryBuilderHandler
    {
        return new QueryBuilderHandler($this->connection);
    }
}
