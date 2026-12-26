<?php

declare(strict_types=1);

/**
 * Value object for a JOIN statement (#56).
 *
 * Shape: ['type' => string, 'table' => mixed, 'joinBuilder' => mixed].
 *
 * @since  0.2.0
 *
 * @author Glynn Quelch <glynn.quelch@gmail.com>
 */

namespace Pixie\QueryBuilder\Statement;

class JoinStatement extends Statement
{
    public function __construct(string $type, mixed $table, mixed $joinBuilder)
    {
        $this->data = [
            'type'        => $type,
            'table'       => $table,
            'joinBuilder' => $joinBuilder,
        ];
    }

    public function getType(): string
    {
        return (string) $this->data['type'];
    }

    public function getTable(): mixed
    {
        return $this->data['table'];
    }

    public function getJoinBuilder(): mixed
    {
        return $this->data['joinBuilder'];
    }
}
