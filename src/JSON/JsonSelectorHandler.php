<?php

namespace Pixie\JSON;

use Pixie\Connection;
use Pixie\Exception;
use Pixie\HasConnection;
use Pixie\QueryBuilder\TablePrefixer;

class JsonSelectorHandler implements HasConnection
{
    use TablePrefixer;

    public function __construct(
        protected Connection $connection,
    ) {
    }

    /**
     * Returns the current connection instance.
     */
    public function getConnection(): Connection
    {
        return $this->connection;
    }

    /**
     * Checks if the passed expression is for JSON
     * this->denotes->json
     */
    public function isJsonSelector(mixed $expression): bool
    {
        return is_string($expression)
        && 2 <= count(array_diff(explode('->', $expression), ['']));
    }

    /**
     * Gets the column name form a potential array
     *
     * @throws Exception if invalid JSON Selector string passed
     */
    public function getColumn(string $expression): string
    {
        return $this->toJsonSelector($expression)->getColumn();
    }

    /**
     * Gets all JSON object keys while removing the column name.
     *
     * @return string[]
     *
     * @throws Exception if invalid JSON Selector string passed
     */
    public function getNodes(string $expression): array
    {
        return $this->toJsonSelector($expression)->getNodes();
    }

    /**
     * Casts a valid JSON selector to a JsonSelector object.
     *
     * @throws Exception if invalid JSON Selector string passed
     */
    public function toJsonSelector(string $expression): JsonSelector
    {
        if (!$this->isJsonSelector($expression)) {
            throw new Exception('JSON expression must contain at least 2 values, the table column and at least 1 node.', 1);
        }

        /**
         * @var string[] check done above
         */
        $parts = array_diff(explode('->', $expression), ['']);

        /**
         * @var string
         */
        $column = array_shift($parts);
        /**
         * @var string[]
         */
        $nodes = $parts;

        return new JsonSelector($column, $nodes);
    }
}
