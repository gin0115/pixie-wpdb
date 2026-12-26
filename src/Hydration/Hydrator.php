<?php

declare(strict_types=1);

/**
 * Handles the hydration of objects/models for results.
 */

namespace Pixie\Hydration;

use Exception;
use stdClass;
use Throwable;

use function is_object;
use function method_exists;
use function trim;
use function ucfirst;

/**
 * @template T of object
 */
class Hydrator
{
    /**
     * @param class-string<T>          $model
     * @param array<string|int, mixed> $constructorArgs
     */
    public function __construct(
        protected string $model = stdClass::class,
        protected array $constructorArgs = [],
    ) {
    }

    /**
     * Map many models
     *
     * @param array<int, object|mixed[]> $sources
     *
     * @return array<T>
     */
    public function fromMany(array $sources): array
    {
        return array_map([$this, 'from'], $sources);
    }

    /**
     * Map a single model
     *
     * @param object|mixed[] $source
     *
     * @return T
     */
    public function from(mixed $source): object
    {
        switch (true) {
            case is_array($source):
                return $this->fromArray($source);

            case is_object($source):
                return $this->fromObject($source);

            default:
                throw new Exception('Models can only be mapped from arrays or objects.', 1);
        }
    }

    /**
     * Maps the model from an array of data.
     *
     * @param array<string, mixed> $source
     *
     * @return T
     */
    protected function fromArray(array $source): object
    {
        $model = $this->newInstance();
        foreach ($source as $key => $value) {
            $this->setProperty($model, $key, $value);
        }

        return $model;
    }

    /**
     * Maps a model from an Object of data
     *
     * @return T
     */
    protected function fromObject(object $source): object
    {
        $vars = get_object_vars($source);

        return $this->fromArray($vars);
    }

    /**
     * Construct an instance of the model
     *
     * @return T
     */
    protected function newInstance(): object
    {
        $class = $this->model;
        try {
            /**
             * @var T
             */
            $instance = empty($this->constructorArgs)
                ? new $class()
                : new $class(...$this->constructorArgs);
        } catch (Throwable $th) {
            throw new Exception("Failed to construct model, {$th->getMessage()}", 1);
        }

        return $instance;
    }

    /**
     * Sets a property to the current model
     *
     * @param T      $model
     *
     * @return T
     */
    protected function setProperty(object $model, string $property, mixed $value): object
    {
        $property = $this->normaliseProperty($property);

        // Attempt to set.
        try {
            switch (true) {
                case method_exists($model, $this->generateSetterMethod($property)):
                    $method = $this->generateSetterMethod($property);
                    $model->$method($value);
                    break;

                case method_exists($model, $this->generateSetterMethod($property, true)):
                    $method = $this->generateSetterMethod($property, true);
                    $model->$method($value);
                    break;

                default:
                    $model->$property = $value;
                    break;
            }
        } catch (Throwable $th) {
            throw new Exception(sprintf('Failed to set %s of %s model, %s', $property, get_class($model), $th->getMessage()), 1);
        }

        return $model;
    }

    /**
     * Normalises a property
     */
    protected function normaliseProperty(string $property): string
    {
        return trim(
            preg_replace('/[^a-z0-9]+/', '_', strtolower($property)) ?: ''
        );
    }

    /**
     * Generates a generic setter method using either underscore [set_property()] or PSR2 style [setProperty()]
     */
    protected function generateSetterMethod(string $property, bool $underscore = false): string
    {
        return $underscore
            ? "set_{$property}"
            : 'set' . ucfirst($property);
    }
}
