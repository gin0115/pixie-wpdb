<?php

namespace Pixie\QueryBuilder;

class NestedCriteria extends QueryBuilderHandler
{
    /**
     * @param string|Raw        $key
     * @param string|mixed|null $operator Can be used as value, if 3rd arg not passed
     * @param mixed|null        $value
     * @param string            $joiner
     *
     * @return $this
     */
    protected function whereHandler($key, $operator = null, $value = null, $joiner = 'AND')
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
