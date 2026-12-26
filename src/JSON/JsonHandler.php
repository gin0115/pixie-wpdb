<?php

namespace Pixie\JSON;

use Pixie\Connection;

class JsonHandler
{
    protected JsonSelectorHandler $jsonSelectorHandler;

    protected JsonExpressionFactory $jsonExpressionFactory;

    public function __construct(
        protected Connection $connection,
    ) {
        $this->jsonSelectorHandler   = new JsonSelectorHandler($connection);
        $this->jsonExpressionFactory = new JsonExpressionFactory($connection);
    }

    /**
     * Returns the JSON Selector Handler
     */
    public function jsonSelectorHandler(): JsonSelectorHandler
    {
        return $this->jsonSelectorHandler;
    }

    /**
     * Returns the JSON Expression library
     */
    public function jsonExpressionFactory(): JsonExpressionFactory
    {
        return $this->jsonExpressionFactory;
    }

    /**
     * Parses a JSON selector and returns as an Extract and Unquote expression.
     */
    public function extractAndUnquoteFromJsonSelector(string $selector): string
    {
        $selector = $this->jsonSelectorHandler()->toJsonSelector($selector);

        return $this->jsonExpressionFactory()->extractAndUnquote(
            $selector->getColumn(),
            $selector->getNodes()
        );
    }

    /**
     * Checks if the passed values is a valid JSON Selector
     */
    public function isJsonSelector(mixed $expression): bool
    {
        return $this->jsonSelectorHandler()->isJsonSelector($expression);
    }
}
