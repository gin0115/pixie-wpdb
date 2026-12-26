<?php

declare(strict_types=1);

/**
 * Value object for an ORDER BY statement (#56).
 *
 * Shape: ['field' => string|Raw, 'type' => string].
 *
 * @since  0.2.0
 *
 * @author Glynn Quelch <glynn.quelch@gmail.com>
 */

namespace Pixie\QueryBuilder\Statement;

class OrderByStatement extends Statement
{
    public function __construct(mixed $field, string $type)
    {
        $this->data = [
            'field' => $field,
            'type'  => $type,
        ];
    }

    public function getField(): mixed
    {
        return $this->data['field'];
    }

    public function getType(): string
    {
        return (string) $this->data['type'];
    }
}
