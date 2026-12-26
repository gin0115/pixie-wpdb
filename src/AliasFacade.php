<?php

namespace Pixie;

use Pixie\QueryBuilder\QueryBuilderHandler;

/**
 * This class gives the ability to access non-static methods statically
 *
 * Class AliasFacade
 */
class AliasFacade
{
    protected static ?QueryBuilderHandler $queryBuilderInstance = null;

    /**
     * @param mixed[] $args
     *
     * @return mixed
     */
    public static function __callStatic(string $method, array $args): mixed
    {
        if (!static::$queryBuilderInstance) {
            static::$queryBuilderInstance = new QueryBuilderHandler();
        }

        // Call the non-static method from the class instance
        $callable = [static::$queryBuilderInstance, $method];

        return is_callable($callable)
            ? call_user_func_array($callable, $args)
            : null;
    }

    public static function setQueryBuilderInstance(?QueryBuilderHandler $queryBuilderInstance): void
    {
        static::$queryBuilderInstance = $queryBuilderInstance;
    }
}
