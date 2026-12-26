<?php

namespace Pixie\JSON;

class JsonSelector
{
    /**
     * @param string[] $nodes
     */
    public function __construct(
        protected string $column,
        protected array $nodes,
    ) {
    }

    /**
     * Get the table column
     */
    public function getColumn(): string
    {
        return $this->column;
    }

    /**
     * Get jSON Nodes
     *
     * @return string[]
     */
    public function getNodes(): array
    {
        return $this->nodes;
    }
}
