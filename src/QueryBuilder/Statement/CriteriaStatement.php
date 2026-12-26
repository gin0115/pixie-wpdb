<?php

declare(strict_types=1);

/**
 * Value object for a criteria statement: where, having and nested/join criteria (#56).
 *
 * Shape: ['key' => mixed, 'operator' => mixed, 'value' => mixed, 'joiner' => string].
 *
 * @since  0.2.0
 *
 * @author Glynn Quelch <glynn.quelch@gmail.com>
 */

namespace Pixie\QueryBuilder\Statement;

class CriteriaStatement extends Statement
{
    public function __construct(mixed $key, mixed $operator, mixed $value, string $joiner)
    {
        $this->data = [
            'key'      => $key,
            'operator' => $operator,
            'value'    => $value,
            'joiner'   => $joiner,
        ];
    }

    public function getKey(): mixed
    {
        return $this->data['key'];
    }

    public function getOperator(): mixed
    {
        return $this->data['operator'];
    }

    public function getValue(): mixed
    {
        return $this->data['value'];
    }

    public function getJoiner(): string
    {
        return (string) $this->data['joiner'];
    }
}
