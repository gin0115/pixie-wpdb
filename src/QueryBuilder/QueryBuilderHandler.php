<?php

namespace Pixie\QueryBuilder;

use Closure;
use Pixie\Binding;
use Pixie\Connection;
use Pixie\Exception;
use Pixie\HasConnection;
use Pixie\Hydration\Hydrator;
use Pixie\JSON\JsonHandler;
use Pixie\JSON\JsonSelectorHandler;
use Pixie\QueryBuilder\Concerns\ChangesRows;
use Pixie\QueryBuilder\Concerns\CombinesQueries;
use Pixie\QueryBuilder\Concerns\FiltersRows;
use Pixie\QueryBuilder\Concerns\ReadsResults;
use Pixie\QueryBuilder\JoinBuilder;
use Pixie\QueryBuilder\QueryObject;
use Pixie\QueryBuilder\Raw;
use Pixie\QueryBuilder\Statement\CriteriaStatement;
use Pixie\QueryBuilder\Statement\JoinStatement;
use Pixie\QueryBuilder\Statement\OrderByStatement;
use Pixie\QueryBuilder\TablePrefixer;
use Pixie\QueryBuilder\Transaction;
use Pixie\QueryBuilder\WPDBAdapter;
use Pixie\WpDbException;
use Throwable;
use wpdb;

use function mb_strlen;

class QueryBuilderHandler implements HasConnection
{
    /**
     * Provides addTablePrefix() and related table-prefixing helpers.
     */
    use TablePrefixer;
    use ChangesRows;
    use CombinesQueries;
    use FiltersRows;
    use ReadsResults;

    protected \Viocon\Container $container;

    protected Connection $connection;

    /**
     * @var array<string, mixed[]|mixed>
     */
    protected array $statements = [];

    /**
     * @var wpdb
     */
    protected $dbInstance;

    /**
     * @var string|string[]|null
     */
    protected string|array|null $sqlStatement = null;

    protected ?string $tablePrefix = null;

    protected WPDBAdapter $adapterInstance;

    /**
     * The mode to return results as.
     * Accepts WPDB constants or class names.
     */
    protected string $fetchMode;

    /**
     * Handler for Json Selectors
     */
    protected JsonHandler $jsonHandler;

    /**
     * When true, a WPDB error after execution throws a WpDbException
     * instead of failing silently. Opt-in, defaults to false for BC.
     */
    protected bool $throwOnError = false;

    /**
     * @param mixed[]                $hydratorConstructorArgs
     *
     * @throws Exception if no connection passed and not previously established
     */
    final public function __construct(
        ?Connection $connection = null,
        string $fetchMode = \OBJECT,
        protected ?array $hydratorConstructorArgs = null,
    ) {
        if (is_null($connection)) {
            // throws if connection not already established.
            $connection = Connection::getStoredConnection();
        }

        // Set all dependencies from connection.
        $this->connection = $connection;
        $this->container  = $this->connection->getContainer();
        $this->dbInstance = $this->connection->getDbInstance();
        $this->setAdapterConfig($this->connection->getAdapterConfig());

        // Set up optional hydration details.
        $this->setFetchMode($fetchMode);

        // Query builder adapter instance
        $this->adapterInstance = $this->container->build(
            WPDBAdapter::class,
            [$this->connection]
        );

        // Setup JSON Selector handler.
        $this->jsonHandler = new JsonHandler($connection);
    }

    /**
     * Sets the config for WPDB
     *
     * @param array<string, mixed> $adapterConfig
     */
    protected function setAdapterConfig(array $adapterConfig): void
    {
        if (isset($adapterConfig[Connection::PREFIX])) {
            $this->tablePrefix = $adapterConfig[Connection::PREFIX];
        }

        if (isset($adapterConfig[Connection::THROW_ON_ERROR])) {
            $this->throwOnError = (bool) $adapterConfig[Connection::THROW_ON_ERROR];
        }
    }

    /**
     * Throws a WpDbException if WPDB reported an error during the last
     * execution and the connection opted in via Connection::THROW_ON_ERROR.
     *
     * @param string|null $sql the statement that was executed, for context
     *
     * @throws WpDbException
     */
    protected function handleQueryError(?string $sql = null): void
    {
        if (false === $this->throwOnError) {
            return;
        }

        if ('' !== $this->dbInstance()->last_error) {
            throw WpDbException::fromWpdb($this->dbInstance(), $sql);
        }
    }

    /**
     * Fetch query results as object of specified type
     *
     * @param  array<int, mixed> $constructorArgs
     */
    public function asObject(string $className, array $constructorArgs = []): static
    {
        return $this->setFetchMode($className, $constructorArgs);
    }

    /**
     * Set the fetch mode
     *
     * @param array<int, mixed>|null $constructorArgs
     */
    public function setFetchMode(string $mode, ?array $constructorArgs = null): static
    {
        $this->fetchMode               = $mode;
        $this->hydratorConstructorArgs = $constructorArgs;

        return $this;
    }

    /**
     * @throws Exception
     */
    public function newQuery(?Connection $connection = null): static
    {
        if (is_null($connection)) {
            $connection = $this->connection;
        }

        $newQuery = $this->constructCurrentBuilderClass($connection);
        $newQuery->setFetchMode($this->getFetchMode(), $this->hydratorConstructorArgs);

        return $newQuery;
    }

    /**
     * Returns a new instance of the current, with the passed connection.
     */
    protected function constructCurrentBuilderClass(Connection $connection): static
    {
        return new static($connection);
    }

    /**
     * Interpolates a query
     *
     * @param  array<mixed> $bindings
     */
    public function interpolateQuery(string $query, array $bindings = []): string
    {
        return $this->adapterInstance->interpolateQuery($query, $bindings);
    }

    /**
     * @param array<int,mixed> $bindings
     */
    public function query(string $sql, array $bindings = []): static
    {
        [$this->sqlStatement] = $this->statement($sql, $bindings);

        return $this;
    }

    /**
     * @param array<int,mixed> $bindings
     *
     * @return array{0:string, 1:float}
     */
    public function statement(string $sql, array $bindings = []): array
    {
        $start        = microtime(true);
        $sqlStatement = empty($bindings) ? $sql : $this->interpolateQuery($sql, $bindings);

        return [$sqlStatement, microtime(true) - $start];
    }

    /**
     * Get all rows
     *
     * @return array<mixed,mixed>|null
     *
     * @throws Exception
     */
    public function get(): mixed
    {
        $eventResult = $this->fireEvents('before-select');
        if (!is_null($eventResult)) {
            return $eventResult;
        }
        $executionTime = 0;
        if (is_null($this->sqlStatement)) {
            $queryObject = $this->getQuery('select');
            $statement   = $this->statement(
                $queryObject->getSql(),
                $queryObject->getBindings()
            );

            $this->sqlStatement = $statement[0];
            $executionTime      = $statement[1];
        }

        $executedSql = is_array($this->sqlStatement) ? (end($this->sqlStatement) ?: '') : $this->sqlStatement;
        $start       = microtime(true);
        $result      = $this->dbInstance()->get_results(
            $executedSql,
            // If we are using the hydrator, return as OBJECT and let the hydrator map the correct model.
            $this->useHydrator() ? OBJECT : $this->getFetchMode() // @phpstan-ignore-line
        );
        $executionTime += microtime(true) - $start;
        $this->handleQueryError(is_string($executedSql) ? $executedSql : null);
        $this->sqlStatement = null;

        // Ensure we have an array of results.
        if (!is_array($result) && null !== $result) {
            $result = [$result];
        }

        // Maybe hydrate the results.
        if (null !== $result && $this->useHydrator()) {
            $result = $this->getHydrator()->fromMany($result);
        }

        $this->fireEvents('after-select', $result, $executionTime);

        return $result;
    }

    /**
     * Returns a populated instance of the Hydrator.
     */
    protected function getHydrator(): Hydrator /* @phpstan-ignore-line */
    {
        $hydrator = new Hydrator($this->getFetchMode(), $this->hydratorConstructorArgs ?? []); /* @phpstan-ignore-line */

        return $hydrator;
    }

    /**
     * Checks if the results should be mapped via the hydrator
     */
    protected function useHydrator(): bool
    {
        return !in_array($this->getFetchMode(), [\ARRAY_A, \ARRAY_N, \OBJECT, \OBJECT_K]);
    }

    /**
     * Find all matching a simple where condition.
     *
     * Shortcut of ->where('key','=','value')->limit(1)->get();
     *
     * @return \stdClass\array<mixed,mixed>|object|null Can return any object using hydrator
     */
    public function first(): mixed
    {
        $this->limit(1);
        $result = $this->get();

        return empty($result) ? null : $result[0];
    }

    /**
     * Find all matching a simple where condition.
     *
     * Shortcut of ->where('key','=','value')->get();
     *
     * @return array<mixed,mixed>|null Can return any object using hydrator
     */
    public function findAll(string $fieldName, mixed $value): mixed
    {
        $this->where($fieldName, '=', $value);

        return $this->get();
    }

    /**
     * @return \stdClass\array<mixed,mixed>|object|null Can return any object using hydrator
     */
    public function find(mixed $value, string $fieldName = 'id'): mixed
    {
        $this->where($fieldName, '=', $value);

        return $this->first();
    }

    /**
     * @return \stdClass\array<mixed,mixed>|object Can return any object using hydrator
     *
     * @throws Exception If fails to find
     */
    public function findOrFail(mixed $value, string $fieldName = 'id'): mixed
    {
        $result = $this->find($value, $fieldName);
        if (null === $result) {
            throw new Exception("Failed to find {$fieldName}={$value}", 1);
        }

        return $result;
    }

    /**
     * Used to handle all aggregation method.
     *
     * @see Taken from the pecee-pixie library - https://github.com/skipperbent/pecee-pixie/
     */
    protected function aggregate(string $type, string|Raw $field = '*'): float
    {
        // Parse a raw expression.
        if ($field instanceof Raw) {
            $field = $this->adapterInstance->parseRaw($field);
        }

        // Potentialy cast field from JSON
        if ($this->jsonHandler->isJsonSelector($field)) {
            $field = $this->jsonHandler->extractAndUnquoteFromJsonSelector($field);
        }

        // Verify that field exists
        if ('*' !== $field && true === isset($this->statements['selects']) && false === \in_array($field, $this->statements['selects'], true)) {
            throw new \Exception(sprintf('Failed %s query - the column %s hasn\'t been selected in the query.', $type, $field));
        }

        if (false === isset($this->statements['tables'])) {
            throw new Exception('No table selected');
        }

        $count = $this
            ->table($this->subQuery($this, 'count'))
            ->select([$this->raw(sprintf('%s(%s) AS field', strtoupper($type), $field))])
            ->first();

        return true === isset($count->field) ? (float)$count->field : 0;
    }

    /**
     * Get count of all the rows for the current query
     *
     * @see Taken from the pecee-pixie library - https://github.com/skipperbent/pecee-pixie/
     *
     * @throws Exception
     */
    public function count(string|Raw $field = '*'): int
    {
        return (int)$this->aggregate('count', $field);
    }

    /**
     * Get the sum for a field in the current query
     *
     * @see Taken from the pecee-pixie library - https://github.com/skipperbent/pecee-pixie/
     *
     * @throws Exception
     */
    public function sum(string|Raw $field): float
    {
        return $this->aggregate('sum', $field);
    }

    /**
     * Get the average for a field in the current query
     *
     * @see Taken from the pecee-pixie library - https://github.com/skipperbent/pecee-pixie/
     *
     * @throws Exception
     */
    public function average(string|Raw $field): float
    {
        return $this->aggregate('avg', $field);
    }

    /**
     * Get the minimum for a field in the current query
     *
     * @see Taken from the pecee-pixie library - https://github.com/skipperbent/pecee-pixie/
     *
     * @throws Exception
     */
    public function min(string|Raw $field): float
    {
        return $this->aggregate('min', $field);
    }

    /**
     * Get the maximum for a field in the current query
     *
     * @see Taken from the pecee-pixie library - https://github.com/skipperbent/pecee-pixie/
     *
     * @throws Exception
     */
    public function max(string|Raw $field): float
    {
        return $this->aggregate('max', $field);
    }

    /**
     * @param bool|array<mixed, mixed> $dataToBePassed
     *
     * @throws Exception
     */
    public function getQuery(string $type = 'select', bool|array $dataToBePassed = []): QueryObject
    {
        $allowedTypes = ['select', 'insert', 'insertignore', 'replace', 'delete', 'update', 'criteriaonly'];
        if (!in_array(strtolower($type), $allowedTypes)) {
            throw new Exception($type . ' is not a known type.', 2);
        }

        $queryArr = $this->adapterInstance->$type($this->statements, $dataToBePassed);

        return $this->container->build(
            QueryObject::class,
            [$queryArr['sql'], $queryArr['bindings'], $this->dbInstance]
        );
    }

    public function subQuery(QueryBuilderHandler $queryBuilder, ?string $alias = null): Raw
    {
        $sql = '(' . $queryBuilder->getQuery()->getRawSql() . ')';
        if (is_string($alias) && 0 !== mb_strlen($alias)) {
            $sql = $sql . ' as ' . $alias;
        }

        return $queryBuilder->raw($sql);
    }

    /**
     * Handles the various insert operations based on the type.
     *
     * @param array<int|string, mixed|mixed[]> $data
     *
     * @return int|int[]|mixed|null can return a single row id, array of row ids, null (for failed) or any other value short circuited from event
     */
    private function doInsert(array $data, string $type): mixed
    {
        $eventResult = $this->fireEvents('before-insert');
        if (!is_null($eventResult)) {
            return $eventResult;
        }

        // If first value is not an array () not a batch insert)
        if (!is_array(current($data))) {
            $queryObject = $this->getQuery($type, $data);

            [$preparedQuery, $executionTime] = $this->statement($queryObject->getSql(), $queryObject->getBindings());
            $this->dbInstance->get_results($preparedQuery);
            $this->handleQueryError(is_string($preparedQuery) ? $preparedQuery : null);

            // Check we have a result.
            $return = 1 === $this->dbInstance->rows_affected ? $this->dbInstance->insert_id : null;
        } else {
            // Its a batch insert
            $return        = [];
            $executionTime = 0;
            foreach ($data as $subData) {
                $queryObject = $this->getQuery($type, $subData);

                [$preparedQuery, $time] = $this->statement($queryObject->getSql(), $queryObject->getBindings());
                $this->dbInstance->get_results($preparedQuery);
                $this->handleQueryError(is_string($preparedQuery) ? $preparedQuery : null);
                $executionTime += $time;

                if (1 === $this->dbInstance->rows_affected) {
                    $return[] = $this->dbInstance->insert_id;
                }
            }
        }

        $this->fireEvents('after-insert', $return, $executionTime);

        return $return;
    }

    /**
     * @param array<int|string, mixed|mixed[]> $data either key=>value array for single or array of arrays for bulk
     *
     * @return int|int[]|mixed|null can return a single row id, array of row ids, null (for failed) or any other value short circuited from event
     */
    public function insert(array $data): mixed
    {
        return $this->doInsert($data, 'insert');
    }

    /**
     * @param array<int|string, mixed|mixed[]> $data either key=>value array for single or array of arrays for bulk
     *
     * @return int|int[]|mixed|null can return a single row id, array of row ids, null (for failed) or any other value short circuited from event
     */
    public function insertIgnore(array $data): mixed
    {
        return $this->doInsert($data, 'insertignore');
    }

    /**
     * @param array<int|string, mixed|mixed[]> $data either key=>value array for single or array of arrays for bulk
     *
     * @return int|int[]|mixed|null can return a single row id, array of row ids, null (for failed) or any other value short circuited from event
     */
    public function replace(array $data): mixed
    {
        return $this->doInsert($data, 'replace');
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return int|null number of row effected, null for none
     */
    public function update(array $data): ?int
    {
        $eventResult = $this->fireEvents('before-update');
        if (!is_null($eventResult)) {
            return $eventResult;
        }
        $queryObject                         = $this->getQuery('update', $data);
        $r                                   = $this->statement($queryObject->getSql(), $queryObject->getBindings());
        [$preparedQuery, $executionTime] = $r;
        $this->dbInstance()->get_results($preparedQuery);
        $this->handleQueryError(is_string($preparedQuery) ? $preparedQuery : null);
        $this->fireEvents('after-update', $queryObject, $executionTime);

        return 0 !== (int) $this->dbInstance()->rows_affected
            ? (int) $this->dbInstance()->rows_affected
            : null;
    }

    /**
     * Update or Insert based on the attributes.
     *
     * @param array<string, mixed> $attributes Conditions to check
     * @param array<string, mixed> $values     Values to add/update
     *
     * @return int|int[]|null will return row id(s) for insert and null for success/fail on update
     */
    public function updateOrInsert(array $attributes, array $values = []): int|array|null
    {
        // Check if existing post exists.
        $query = clone $this;
        foreach ($attributes as $column => $value) {
            $query->where($column, $value);
        }

        // If we have a result, update it.
        if (null !== $query->first()) {
            foreach ($attributes as $column => $value) {
                $this->where($column, $value);
            }

            return $this->update($values);
        }

        // Else insert
        return $this->insert($values);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function onDuplicateKeyUpdate(array $data): static
    {
        $this->addStatement('onduplicate', $data);

        return $this;
    }

    /**
     * @return mixed number of rows effected or shortcircuited response
     */
    public function delete(): mixed
    {
        $eventResult = $this->fireEvents('before-delete');
        if (!is_null($eventResult)) {
            return $eventResult;
        }

        $queryObject = $this->getQuery('delete');

        [$preparedQuery, $executionTime] = $this->statement($queryObject->getSql(), $queryObject->getBindings());
        $this->dbInstance()->get_results($preparedQuery);
        $this->handleQueryError(is_string($preparedQuery) ? $preparedQuery : null);
        $this->fireEvents('after-delete', $queryObject, $executionTime);

        return $this->dbInstance()->rows_affected;
    }

    /**
     * @param string|array<int|string, string>|Raw ...$tables Use ['table' => 'alias'] for an alias.
     *
     * @throws Exception
     */
    public function table(string|array|Raw ...$tables): static
    {
        $instance =  $this->constructCurrentBuilderClass($this->connection);
        $this->setFetchMode($this->getFetchMode(), $this->hydratorConstructorArgs);
        $tables = $this->normalizeAliasedTables($tables);
        $tables = $this->addTablePrefix($tables, false);
        $instance->addStatement('tables', $tables);

        return $instance;
    }

    /**
     * Expands any table arguments supplied as a ['table' => 'alias'] array into
     * the flat table map used internally, so a table can be aliased the same way
     * a select field is. Scalar/Raw/Closure tables are passed through untouched.
     *
     * @param array<int|string, mixed> $tables
     *
     * @return array<int|string, mixed>
     */
    protected function normalizeAliasedTables(array $tables): array
    {
        $normalized = [];
        foreach ($tables as $key => $table) {
            // A ['table' => 'alias'] map passed as a single variadic argument.
            if (is_int($key) && is_array($table)) {
                foreach ($table as $realTable => $alias) {
                    $normalized[$realTable] = $alias;
                }
                continue;
            }

            $normalized[$key] = $table;
        }

        return $normalized;
    }

    /**
     * @param string|array<int|string, string>|Raw ...$tables Use ['table' => 'alias'] for an alias.
     */
    public function from(string|array|Raw ...$tables): static
    {
        $tables = $this->normalizeAliasedTables($tables);
        $tables = $this->addTablePrefix($tables, false);
        $this->addStatement('tables', $tables);

        return $this;
    }

    /**
     * Conditionally apply modifications to the query (Eloquent-style).
     *
     * When $conditional is truthy the $true closure is invoked with this query
     * builder; otherwise the optional $false closure is invoked. Whatever the
     * invoked closure returns is passed back (so it can return its own value),
     * falling back to this builder instance for fluent chaining.
     *
     * @param bool         $conditional whether to apply the $true branch
     * @param Closure      $true        Applied when $conditional is true. Receives $this.
     * @param Closure|null $false       Applied when $conditional is false. Receives $this.
     */
    public function when(bool $conditional, Closure $true, ?Closure $false = null): mixed
    {
        if ($conditional) {
            $result = $true($this);
        } elseif (null !== $false) {
            $result = $false($this);
        } else {
            return $this;
        }

        return $result ?? $this;
    }

    /**
     * @param string|string[]|Raw[]|array<string, string> $fields
     */
    public function select(string|array|Raw $fields): static
    {
        if (!is_array($fields)) {
            $fields = func_get_args();
        }

        foreach ($fields as $field => $alias) {
            // If we have a JSON expression
            if ($this->jsonHandler->isJsonSelector($field)) {
                $field = $this->jsonHandler->extractAndUnquoteFromJsonSelector($field);
            }

            // If no alias passed, but field is for JSON. thrown an exception.
            if (is_numeric($field) && is_string($alias) && $this->jsonHandler->isJsonSelector($alias)) {
                throw new Exception('An alias must be used if you wish to select from JSON Object', 1);
            }

            // Treat each array as a single table, to retain order added
            $field = is_numeric($field)
                ? $alias // If single colum
                : [$field => $alias]; // Has alias

            $field = $this->addTablePrefix($field);
            $this->addStatement('selects', $field);
        }

        return $this;
    }

    /**
     * @param string|string[]|Raw[]|array<string, string> $fields
     */
    public function selectDistinct(string|array|Raw $fields): static
    {
        $this->select($fields);
        $this->addStatement('distinct', true);

        return $this;
    }

    /**
     * @param string|string[] $field either the single field or an array of fields
     */
    public function groupBy(string|array|Raw $field): static
    {
        $field = $this->addTablePrefix($field);
        $this->addStatement('groupBys', $field);

        return $this;
    }

    /**
     * @param string|array<string|int, mixed> $fields
     */
    public function orderBy(string|array|Raw $fields, string $defaultDirection = 'ASC'): static
    {
        if (!is_array($fields)) {
            $fields = [$fields];
        }

        foreach ($fields as $key => $value) {
            $field = $key;
            $type  = $value;
            if (is_int($key)) {
                $field = $value;
                $type  = $defaultDirection;
            }

            if (is_string($field) && $this->jsonHandler->isJsonSelector($field)) {
                $field = $this->jsonHandler->extractAndUnquoteFromJsonSelector($field);
            }

            if (!$field instanceof Raw) {
                $field = $this->addTablePrefix($field);
            }
            $this->statements['orderBys'][] = new OrderByStatement($field, $type);
        }

        return $this;
    }

    /**
     * @param  string|Raw          $key              The database column which holds the JSON value
     * @param  string|Raw|string[] $jsonKey          The json key/index to search
     * @param  string|null         $cast             Optional SQL type to CAST the extracted value to (#28),
     *                                               e.g. 'UNSIGNED' or 'DECIMAL(10,2)'. Null = no cast
     *                                               (BC).
     */
    public function orderByJson(string|Raw $key, string|Raw|array $jsonKey, string $defaultDirection = 'ASC', ?string $cast = null): static
    {
        $factory = $this->jsonHandler->jsonExpressionFactory();
        $key     = null !== $cast
            ? $factory->orderByCast($key, $jsonKey, $cast)
            : $factory->extractAndUnquote($key, $jsonKey);

        return $this->orderBy($key, $defaultDirection);
    }

    public function limit(int $limit): static
    {
        $this->statements['limit'] = $limit;

        return $this;
    }

    public function offset(int $offset): static
    {
        $this->statements['offset'] = $offset;

        return $this;
    }

    /**
     * @param string|string[]|Raw|Raw[] $key
     */
    public function having(string|array|Raw $key, string $operator, mixed $value, string $joiner = 'AND'): static
    {
        $key                           = $this->addTablePrefix($key);
        $this->statements['havings'][] = new CriteriaStatement($key, $operator, $value, $joiner);

        return $this;
    }

    /**
     * @param string|string[]|Raw|Raw[] $key
     */
    public function orHaving(string|array|Raw $key, string $operator, mixed $value): static
    {
        return $this->having($key, $operator, $value, 'OR');
    }

    /**
     * @param string|mixed|null $operator Can be used as value, if 3rd arg not passed
     */
    public function where(string|Raw|Closure $key, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 2 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereHandler($key, $operator, $value);
    }

    /**
     * @param string|Raw|Closure(QueryBuilderHandler):void $key
     * @param string|mixed|null                             $operator Can be used as value, if 3rd arg not passed
     */
    public function orWhere(string|Raw|Closure $key, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 2 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereHandler($key, $operator, $value, 'OR');
    }

    /**
     * @param string|mixed|null $operator Can be used as value, if 3rd arg not passed
     */
    public function whereNot(string|Raw|Closure $key, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 2 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereHandler($key, $operator, $value, 'AND NOT');
    }

    /**
     * @param string|mixed|null $operator Can be used as value, if 3rd arg not passed
     */
    public function orWhereNot(string|Raw|Closure $key, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 2 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereHandler($key, $operator, $value, 'OR NOT');
    }

    /**
     * @param mixed[]|string|Raw $values
     */
    public function whereIn(string|Raw $key, array|string|Raw $values): static
    {
        return $this->whereHandler($key, 'IN', $values, 'AND');
    }

    /**
     * @param mixed[]|string|Raw $values
     */
    public function whereNotIn(string|Raw $key, array|string|Raw $values): static
    {
        return $this->whereHandler($key, 'NOT IN', $values, 'AND');
    }

    /**
     * @param mixed[]|string|Raw $values
     */
    public function orWhereIn(string|Raw $key, array|string|Raw $values): static
    {
        return $this->whereHandler($key, 'IN', $values, 'OR');
    }

    /**
     * @param mixed[]|string|Raw $values
     */
    public function orWhereNotIn(string|Raw $key, array|string|Raw $values): static
    {
        return $this->whereHandler($key, 'NOT IN', $values, 'OR');
    }

    public function whereBetween(string|Raw $key, mixed $valueFrom, mixed $valueTo): static
    {
        return $this->whereHandler($key, 'BETWEEN', [$valueFrom, $valueTo], 'AND');
    }

    public function orWhereBetween(string|Raw $key, mixed $valueFrom, mixed $valueTo): static
    {
        return $this->whereHandler($key, 'BETWEEN', [$valueFrom, $valueTo], 'OR');
    }

    /**
     * Handles all function call based where conditions
     *
     * @param  string|mixed|null $operator Can be used as value, if 3rd arg not passed
     */
    protected function whereFunctionCallHandler(string|Raw $key, string $function, mixed $operator, mixed $value, string $joiner = 'AND'): static
    {
        return $this->whereHandler(\sprintf('%s(%s)', $function, $this->columnSql($key)), $operator, $value, $joiner);
    }

    /**
     * @param  string|mixed|null $operator Can be used as value, if 3rd arg not passed
     */
    public function whereMonth(string|Raw $key, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 2 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereFunctionCallHandler($key, 'MONTH', $operator, $value);
    }

    /**
     * @param  string|mixed|null $operator Can be used as value, if 3rd arg not passed
     */
    public function whereDay(string|Raw $key, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 2 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereFunctionCallHandler($key, 'DAY', $operator, $value);
    }

    /**
     * @param  string|mixed|null $operator Can be used as value, if 3rd arg not passed
     */
    public function whereYear(string|Raw $key, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 2 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereFunctionCallHandler($key, 'YEAR', $operator, $value);
    }

    /**
     * @param  string|mixed|null $operator Can be used as value, if 3rd arg not passed
     */
    public function whereDate(string|Raw $key, mixed $operator = null, mixed $value = null): static
    {
        [$operator, $value] = 2 === func_num_args() ? ['=', $operator] : [$operator, $value];

        return $this->whereFunctionCallHandler($key, 'DATE', $operator, $value);
    }

    public function whereNull(string|Raw|Closure $key): static
    {
        return $this->whereNullHandler($key);
    }

    public function whereNotNull(string|Raw|Closure $key): static
    {
        return $this->whereNullHandler($key, 'NOT');
    }

    public function orWhereNull(string|Raw|Closure $key): static
    {
        return $this->whereNullHandler($key, '', 'or');
    }

    public function orWhereNotNull(string|Raw|Closure $key): static
    {
        return $this->whereNullHandler($key, 'NOT', 'or');
    }

    protected function whereNullHandler(string|Raw|Closure $key, string $prefix = '', string $operator = ''): static
    {
        if ($key instanceof Closure) {
            throw new Exception('Key used for whereNull condition must be a string or raw exrpession.', 1);
        }

        $prefix = 0 === mb_strlen($prefix) ? '' : " {$prefix}";
        $key    = $this->columnSql($key);

        return $this->{$operator . 'Where'}($this->raw("{$key} IS{$prefix} NULL"));
    }

    /**
     * Runs a transaction
     *
     * @param Closure(Transaction):void $callback
     */
    public function transaction(Closure $callback): static
    {
        try {
            // Begin the transaction
            $this->dbInstance->query('START TRANSACTION');

            // Get the Transaction class
            $transaction = $this->container->build(Transaction::class, [$this->connection]);

            $this->handleTransactionCall($callback, $transaction);

            // If no errors have been thrown or the transaction wasn't completed within
            $this->dbInstance->query('COMMIT');

            return $this;
        } catch (TransactionHaltException $e) {
            // Commit or rollback behavior has been handled in the closure, so exit
            return $this;
        } catch (\Exception $e) {
            // something happened, rollback changes
            $this->dbInstance->query('ROLLBACK');

            return $this;
        }
    }

    /**
     * Handles the transaction call.
     * Catches any WPDB Errors (printed)
     *
     * @throws Exception
     */
    protected function handleTransactionCall(Closure $callback, Transaction $transaction): void
    {
        try {
            ob_start();
            $callback($transaction);
            $output = ob_get_clean() ?: '';
        } catch (Throwable $th) {
            ob_end_clean();
            throw $th;
        }

        // If we caught an error, throw an exception.
        if (0 !== mb_strlen($output)) {
            throw new Exception($output);
        }
    }

    /**
     * JOIN JOIN
     **/
    /**
     * JOIN
     **/
    /**
     * JOIN JOIN
     **/

    /**
     * @param string|array<int|string, string>|Raw $table
     */
    public function join(string|array|Raw $table, string|Raw|Closure $key, ?string $operator = null, mixed $value = null, string $type = 'inner'): static
    {
        // Potentially cast key from JSON
        if (is_string($key) && $this->jsonHandler->isJsonSelector($key)) {
            $key = $this->jsonHandler->extractAndUnquoteFromJsonSelector($key);
        }

        // Potentially cast value from json
        if (is_string($value) && $this->jsonHandler->isJsonSelector($value)) {
            $value = $this->jsonHandler->extractAndUnquoteFromJsonSelector($value);
        }

        if (!$key instanceof Closure) {
            $key = function ($joinBuilder) use ($key, $operator, $value) {
                $joinBuilder->on($key, $operator, $value);
            };
        }

        // Build a new JoinBuilder class, keep it by reference so any changes made
        // in the closure should reflect here
        $joinBuilder = $this->container->build(JoinBuilder::class, [$this->connection]);
        $joinBuilder = &$joinBuilder;
        // Call the closure with our new joinBuilder object
        $key($joinBuilder);
        $table = $this->addTablePrefix($table, false);
        // Get the criteria only query from the joinBuilder object
        $this->statements['joins'][] = new JoinStatement($type, $table, $joinBuilder);

        return $this;
    }

    /**
     * @param string|array<int|string, string>|Raw $table
     */
    public function leftJoin(string|array|Raw $table, string|Raw|Closure $key, ?string $operator = null, mixed $value = null): static
    {
        return $this->join($table, $key, $operator, $value, 'left');
    }

    /**
     * @param string|array<int|string, string>|Raw $table
     */
    public function rightJoin(string|array|Raw $table, string|Raw|Closure $key, ?string $operator = null, mixed $value = null): static
    {
        return $this->join($table, $key, $operator, $value, 'right');
    }

    /**
     * @param string|array<int|string, string>|Raw $table
     */
    public function innerJoin(string|array|Raw $table, string|Raw|Closure $key, ?string $operator = null, mixed $value = null): static
    {
        return $this->join($table, $key, $operator, $value, 'inner');
    }

    /**
     * @param string|array<int|string, string>|Raw $table
     */
    public function crossJoin(string|array|Raw $table, string|Raw|Closure $key, ?string $operator = null, mixed $value = null): static
    {
        return $this->join($table, $key, $operator, $value, 'cross');
    }

    /**
     * @param string|array<int|string, string>|Raw $table
     */
    public function outerJoin(string|array|Raw $table, string|Raw|Closure $key, ?string $operator = null, mixed $value = null): static
    {
        return $this->join($table, $key, $operator, $value, 'full outer');
    }

    /**
     * Shortcut to join 2 tables on the same key name with equals
     *
     * @throws Exception If base table is set as more than 1 or 0
     */
    public function joinUsing(string $table, string $key, string $type = 'INNER'): static
    {
        if (!array_key_exists('tables', $this->statements) || 1 !== count($this->statements['tables'])) {
            throw new Exception('JoinUsing can only be used with a single table set as the base of the query', 1);
        }
        $baseTable = end($this->statements['tables']);

        // The base table is already prefixed and join() will add it again.
        $prefix = (string) $this->tablePrefix;
        if (is_string($baseTable) && '' !== $prefix && 0 === strpos($baseTable, $prefix)) {
            $baseTable = substr($baseTable, strlen($prefix));
        }

        return $this->join($table, "{$table}.{$key}", '=', "{$baseTable}.{$key}", $type);
    }

    /**
     * Add a raw query
     *
     * @param mixed|mixed[] $bindings
     */
    public function raw(string|Raw $value, mixed $bindings = []): Raw
    {
        return new Raw($value, $bindings);
    }

    /**
     * Return wpdb instance
     */
    public function dbInstance(): wpdb
    {
        return $this->dbInstance;
    }

    public function setConnection(Connection $connection): static
    {
        $this->connection = $connection;

        return $this;
    }

    public function getConnection(): Connection
    {
        return $this->connection;
    }

    protected function whereHandler(string|Raw|Closure $key, ?string $operator = null, mixed $value = null, string $joiner = 'AND'): static
    {
        $this->statements['wheres'][] = $this->criteria($key, $operator, $value, $joiner);

        return $this;
    }

    /**
     * Creates a condition, using IS NULL and IS NOT NULL to compare with null.
     */
    protected function criteria(string|Raw|Closure $key, ?string $operator, mixed $value, string $joiner): CriteriaStatement
    {
        if (!$key instanceof Closure) {
            $key = $this->columnSql($key);
        }

        $nullCheck = match (null === $value ? strtoupper((string) $operator) : '') {
            '=', 'IS'            => ' IS NULL',
            '!=', '<>', 'IS NOT' => ' IS NOT NULL',
            default              => null,
        };

        return null !== $nullCheck && is_string($key)
            ? new CriteriaStatement($key . $nullCheck, null, null, $joiner)
            : new CriteriaStatement($key, $operator, $value, $joiner);
    }

    /**
     * The SQL for a column, which can be a name, a JSON selector or a raw expression.
     */
    protected function columnSql(string|Raw $column): string
    {
        if ($column instanceof Raw) {
            return $this->adapterInstance->parseRaw($column);
        }

        return $this->jsonHandler->isJsonSelector($column)
            ? $this->jsonHandler->extractAndUnquoteFromJsonSelector($column)
            : (string) $this->addTablePrefix($column);
    }

    /**
     * @param mixed|mixed[]|bool $value
     */
    protected function addStatement(string $key, mixed $value): void
    {
        if (!is_array($value)) {
            $value = [$value];
        }

        if (!array_key_exists($key, $this->statements)) {
            $this->statements[$key] = $value;
        } else {
            $this->statements[$key] = array_merge($this->statements[$key], $value);
        }
    }

    public function getEvent(string $event, string|Raw $table = ':any'): ?callable
    {
        return $this->connection->getEventHandler()->getEvent($event, $table);
    }

    public function registerEvent(string $event, string|Raw $table, Closure $action): void
    {
        $table = $table ?: ':any';

        if (':any' != $table) {
            $table = $this->addTablePrefix($table, false);
        }

        $this->connection->getEventHandler()->registerEvent($event, $table, $action);
    }

    public function removeEvent(string $event, string|Raw $table = ':any'): void
    {
        if (':any' != $table) {
            $table = $this->addTablePrefix($table, false);
        }

        $this->connection->getEventHandler()->removeEvent($event, $table);
    }

    public function fireEvents(string $event): mixed
    {
        $params = func_get_args(); // @todo Replace this with an easier to read alteratnive
        array_unshift($params, $this);

        return call_user_func_array([$this->connection->getEventHandler(), 'fireEvents'], $params);
    }

    /**
     * @return array<string, mixed[]>
     */
    public function getStatements(): array
    {
        return $this->statements;
    }

    /**
     * @return string will return WPDB Fetch mode
     */
    public function getFetchMode(): string
    {
        return $this->fetchMode;
    }

    /**
     * Returns an NEW instance of the JSON builder populated with the same connection and hydrator details.
     */
    public function jsonBuilder(): JsonQueryBuilder
    {
        return new JsonQueryBuilder($this->getConnection(), $this->getFetchMode(), $this->hydratorConstructorArgs);
    }
}
