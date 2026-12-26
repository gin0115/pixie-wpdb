<?php

namespace Pixie;

use Exception;
use Pixie\AliasFacade;
use Pixie\EventHandler;
use Pixie\QueryBuilder\QueryBuilderHandler;
use Viocon\Container;
use wpdb;

use function mb_strlen;

class Connection
{
    /**
     * Config keys
     */
    public const CLONE_WPDB        = 'clone_wpdb';
    public const PREFIX            = 'prefix';
    public const SHOW_ERRORS       = 'show_errors';
    public const USE_WPDB_PREFIX   = 'use_wpdb_prefix';
    public const THROW_ON_ERROR    = 'throw_on_error';

    protected Container $container;

    protected string $adapter;

    /**
     * @var array<string, mixed>
     */
    protected array $adapterConfig;

    /**
     * @var wpdb
     */
    protected $dbInstance;

    protected static ?Connection $storedConnection = null;

    protected EventHandler $eventHandler;

    /**
     * @param array<string, mixed> $adapterConfig
     */
    public function __construct(
        wpdb $wpdb,
        array $adapterConfig = [],
        ?string $alias = null,
        ?Container $container = null
    ) {
        $this->setAdapterConfig($adapterConfig);
        $this->dbInstance = $this->configureWpdb($wpdb);

        $this->container    = $container ?? new Container();
        $this->eventHandler = $this->container->build(EventHandler::class);

        if ($alias) {
            $this->createAlias($alias);
        }

        // Preserve the first database connection with a static property
        if (!static::$storedConnection) {
            static::$storedConnection = $this;
        }
    }

    /**
     * Configures the instance of WPDB based on adaptor config values.
     */
    protected function configureWpdb(wpdb $wpdb): wpdb
    {
        // Maybe clone instance.
        if (array_key_exists(self::CLONE_WPDB, $this->adapterConfig)
            && true === $this->adapterConfig[self::CLONE_WPDB]
        ) {
            $wpdb = clone $wpdb;
        }

        // Maybe set the prefix to WPDB's.
        if (array_key_exists(self::USE_WPDB_PREFIX, $this->adapterConfig)
            && 0 < mb_strlen($this->adapterConfig[self::USE_WPDB_PREFIX])
        ) {
            $this->adapterConfig[self::PREFIX] = $wpdb->prefix;
        }

        // Maybe configure errors
        if (array_key_exists(self::SHOW_ERRORS, $this->adapterConfig)) {
            // Based in its value.
            if (true === (bool) $this->adapterConfig[self::SHOW_ERRORS]) {
                $wpdb->show_errors(true);
                $wpdb->suppress_errors(false);
            } else {
                $wpdb->show_errors(false);
                $wpdb->suppress_errors(true);
            }
        }

        return $wpdb;
    }

    /**
     * Create an easily accessible query builder alias
     */
    public function createAlias(string $alias): void
    {
        class_alias(AliasFacade::class, $alias);
        $builder = $this->container->build(QueryBuilderHandler::class, [$this]);
        AliasFacade::setQueryBuilderInstance($builder);
    }

    /**
     * Returns an instance of Query Builder
     */
    public function getQueryBuilder(): QueryBuilderHandler
    {
        return $this->container->build(QueryBuilderHandler::class, [$this]);
    }

    public function setDbInstance(wpdb $wpdb): static
    {
        $this->dbInstance = $wpdb;

        return $this;
    }

    /**
     * @return wpdb
     */
    public function getDbInstance()
    {
        return $this->dbInstance;
    }

    /**
     * @param array<string, mixed> $adapterConfig
     */
    public function setAdapterConfig(array $adapterConfig): static
    {
        $this->adapterConfig = $adapterConfig;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getAdapterConfig(): array
    {
        return $this->adapterConfig;
    }

    public function getContainer(): Container
    {
        return $this->container;
    }

    public function getEventHandler(): EventHandler
    {
        return $this->eventHandler;
    }

    /**
     * Returns the initial instance created.
     *
     * @throws Exception If connection not already established
     */
    public static function getStoredConnection(): Connection
    {
        if (null === static::$storedConnection) {
            throw new Exception('No initial instance of Connection created');
        }

        return static::$storedConnection;
    }
}
