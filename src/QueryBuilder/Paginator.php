<?php

declare(strict_types=1);

/**
 * A page of results.
 *
 * @since  1.0.0
 *
 * @author Glynn Quelch <glynn.quelch@gmail.com>
 */

namespace Pixie\QueryBuilder;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use JsonSerializable;

use function ceil;
use function count;
use function max;

/**
 * @implements IteratorAggregate<int|string, mixed>
 */
class Paginator implements Countable, IteratorAggregate, JsonSerializable
{
    /**
     * @param array<int|string, mixed> $items
     * @param int|null                 $total Null if the rows were not counted.
     */
    public function __construct(
        protected readonly array $items,
        protected readonly int $perPage,
        protected readonly int $currentPage,
        protected readonly bool $hasMorePages,
        protected readonly ?int $total = null,
    ) {
    }

    /**
     * @return array<int|string, mixed>
     */
    public function items(): array
    {
        return $this->items;
    }

    /**
     * The number of rows on every page, null from simplePaginate().
     */
    public function total(): ?int
    {
        return $this->total;
    }

    public function perPage(): int
    {
        return $this->perPage;
    }

    public function currentPage(): int
    {
        return $this->currentPage;
    }

    /**
     * The number of the last page, null from simplePaginate().
     */
    public function lastPage(): ?int
    {
        return null === $this->total ? null : max(1, (int) ceil($this->total / $this->perPage));
    }

    public function hasMorePages(): bool
    {
        return $this->hasMorePages;
    }

    /**
     * The number of rows on this page.
     */
    public function count(): int
    {
        return count($this->items);
    }

    /**
     * @return ArrayIterator<int|string, mixed>
     */
    public function getIterator(): ArrayIterator
    {
        return new ArrayIterator($this->items);
    }

    /**
     * @return array{items: array<int|string, mixed>, per_page: int, current_page: int, last_page: int|null, has_more_pages: bool, total: int|null}
     */
    public function jsonSerialize(): array
    {
        return [
            'items'          => $this->items,
            'per_page'       => $this->perPage,
            'current_page'   => $this->currentPage,
            'last_page'      => $this->lastPage(),
            'has_more_pages' => $this->hasMorePages,
            'total'          => $this->total,
        ];
    }
}
