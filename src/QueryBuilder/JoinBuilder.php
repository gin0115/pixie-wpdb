<?php

namespace Pixie\QueryBuilder;

use Pixie\QueryBuilder\Statement\CriteriaStatement;

class JoinBuilder extends QueryBuilderHandler
{
    public function on(string|Raw $key, ?string $operator, mixed $value): static
    {
        return $this->joinHandler($key, $operator, $value, 'AND');
    }

    public function orOn(string|Raw $key, ?string $operator, mixed $value): static
    {
        return $this->joinHandler($key, $operator, $value, 'OR');
    }

    protected function joinHandler(string|Raw $key, ?string $operator = null, mixed $value = null, string $joiner = 'AND'): static
    {
        $key                            = $this->addTablePrefix($key);
        $value                          = $this->addTablePrefix($value);
        $this->statements['criteria'][] = new CriteriaStatement($key, $operator, $value, $joiner);

        return $this;
    }
}
