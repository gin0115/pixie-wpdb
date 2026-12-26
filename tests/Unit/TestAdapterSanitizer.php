<?php

declare(strict_types=1);

/**
 * Tests for the sanitizer used by the adapter (#48).
 *
 * @since 0.2.0
 * @author Glynn Quelch <glynn.quelch@gmail.com>
 */

namespace Pixie\Tests\Unit;

use Closure;
use WP_UnitTestCase;
use Pixie\Connection;
use Pixie\QueryBuilder\Raw;
use Pixie\Tests\Logable_WPDB;
use Pixie\QueryBuilder\WPDBAdapter;

class TestAdapterSanitizer extends WP_UnitTestCase
{
    private function getAdapter(): WPDBAdapter
    {
        return new WPDBAdapter(new Connection(new Logable_WPDB(), []));
    }

    /** @testdox [#48] The adapter sanitizer handles plain fields. */
    public function testSanitizerHandlesPlainField(): void
    {
        $adapter = $this->getAdapter();
        // Default adapter sanitizer is empty, so the value is returned untouched.
        $this->assertEquals('my_table.id', $adapter->sanitizer()->wrap('my_table.id'));
    }

    /** @testdox [#48] The adapter sanitizer leaves a "*" untouched. */
    public function testSanitizerKeepsStar(): void
    {
        $this->assertEquals('*', $this->getAdapter()->sanitizer()->wrap('*'));
    }

    /** @testdox [#48] The adapter sanitizer parses a Raw value to a string. */
    public function testSanitizerParsesRaw(): void
    {
        $result = $this->getAdapter()->sanitizer()->wrap(new Raw('COUNT(*)'));
        $this->assertEquals('COUNT(*)', $result);
    }

    /** @testdox [#48] The adapter sanitizer returns a Closure unchanged. */
    public function testSanitizerReturnsClosure(): void
    {
        $closure = function (): void {
        };
        $this->assertSame($closure, $this->getAdapter()->sanitizer()->wrap($closure));
    }
}
