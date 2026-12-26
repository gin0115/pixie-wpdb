<?php

namespace Pixie;

use Pixie\Exception;
use Pixie\QueryBuilder\Raw;

class Binding
{
    public const STRING = '%s';
    public const BOOL   = '%d';
    public const INT    = '%d';
    public const FLOAT  = '%f';
    public const JSON   = '%s';
    public const RAW    = ':RAW';

    /**
     * Denotes if the field is a RAW value
     */
    protected bool $isRaw = false;

    public function __construct(
        protected mixed $value,
        protected ?string $type = null,
    ) {
        $this->verifyType($type);
        if (self::RAW === $type) {
            $this->isRaw = true;
        }
    }

    /**
     * Creates a binding for a String
     */
    public static function asString(mixed $value): self
    {
        return new self($value, self::STRING);
    }

    /**
     * Creates a binding for a Float
     */
    public static function asFloat(mixed $value): self
    {
        return new self($value, self::FLOAT);
    }

    /**
     * Creates a binding for a Int
     */
    public static function asInt(mixed $value): self
    {
        return new self($value, self::INT);
    }

    /**
     * Creates a binding for a Bool
     */
    public static function asBool(mixed $value): self
    {
        return new self($value, self::BOOL);
    }

    /**
     * Creates a binding for a JSON
     */
    public static function asJSON(mixed $value): self
    {
        return new self($value, self::JSON);
    }

    /**
     * Creates a binding for a Raw
     */
    public static function asRaw(mixed $value): self
    {
        return new self($value, self::RAW);
    }

    /**
     * Verifies that the passed type is allowed
     *
     * @throws Exception if not a valid type
     */
    protected function verifyType(?string $type): void
    {
        $validTypes = [self::STRING, self::BOOL, self::FLOAT, self::INT, self::JSON, self::RAW];
        if (null !== $type && !in_array($type, $validTypes, true)) {
            throw new Exception("{$type} is not a valid type to use for Bindings.", 1);
        }
    }

    /**
     * Checks if we have a type that will bind.
     */
    public function hasTypeDefined(): bool
    {
        return !\in_array($this->type, [null, self::RAW], true);
    }

    /**
     * Returns the bindings values
     */
    public function getValue(): mixed
    {
        return !$this->hasTypeDefined()
            ? new Raw($this->value)
            : $this->value;
    }

    /**
     * Gets the types format Conversion Specifier
     */
    public function getType(): ?string
    {
        return $this->type;
    }

    /**
     * Get denotes if the field is a RAW value
     */
    public function isRaw(): bool
    {
        return $this->isRaw;
    }
}
