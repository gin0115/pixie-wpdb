<?php

namespace Pixie\QueryBuilder;

use Stringable;

class Raw implements Stringable
{
    protected string $value;

    /**
     * @var mixed[]
     */
    protected array $bindings;

    /**
     * @param mixed|mixed[] $bindings
     */
    public function __construct(string|int|float|Stringable $value, mixed $bindings = [])
    {
        $this->value    = (string)$value;
        $this->bindings = (array)$bindings;
    }

    /**
     * Create a Raw instance with no bindings
     */
    public static function val(string $value): self
    {
        return new self($value, []);
    }

    /**
     * Returns the current bindings
     *
     * @return mixed[]
     */
    public function getBindings(): array
    {
        return $this->bindings;
    }

    /**
     * Returns the current value held.
     */
    public function getValue(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
