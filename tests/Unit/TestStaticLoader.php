<?php

declare(strict_types=1);

/**
 * Unit tests for the static autoloader
 *
 * @package PinkCrab\Test_Helpers
 * @author Glynn Quelch glynn@pinkcrab.co.uk
 * @since 0.0.1
 */

namespace Pixie\Tests\Unit;

class TestStaticLoader extends \WP_UnitTestCase
{

    /** @testdox It should be possible to include the static loader via PHP and only have files required if the class it contains isnt already defined. */
    public function testLoaderDoesntLoadAlreadyLoadedClasses(): void
    {
        try {
            require SRC_PATH . '/loader.php';
        } catch (\Throwable $th) {
            $this->fail($th->getMessage());
        }
        $this->assertTrue(true);
    }

    /** @testdox It should be possible to require the loader.php file and have no errors thrown due to incorrect paths. */
    public function testLoaderThrowsNoErrorsBeingIncluded(): void
    {
        try {
            \shell_exec('php ' . SRC_PATH . '/loader.php 2>&1');
        } catch (\Throwable $th) {
            $this->fail($th->getMessage());
        }
        $this->assertTrue(true);
    }

    /** @testdox The loader should be enough to use Pixie without Composer's autoloader. */
    public function testLoaderWorksWithoutComposer(): void
    {
        $code = 'define("OBJECT", "OBJECT"); class wpdb { public $prefix = ""; }'
            . sprintf('require %s;', var_export((new \ReflectionClass(\Viocon\Container::class))->getFileName(), true))
            . sprintf('require %s;', var_export(SRC_PATH . '/loader.php', true))
            . '$builder = new Pixie\QueryBuilder\QueryBuilderHandler(new Pixie\Connection(new wpdb()));'
            . 'echo $builder->table("foo")->whereRaw("a = 1")->toSql();';

        exec(PHP_BINARY . ' -d xdebug.mode=off -r ' . escapeshellarg($code) . ' 2>&1', $output, $exit);

        $this->assertSame('SELECT * FROM foo WHERE a = 1', implode("\n", $output));
        $this->assertSame(0, $exit);
    }

    /** @testdox The loader should include every file. */
    public function testLoaderIncludesEveryFile(): void
    {
        $loader = (string) file_get_contents(SRC_PATH . '/loader.php');
        $files  = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(SRC_PATH, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($files as $file) {
            $path = str_replace(SRC_PATH, '', $file->getPathname());
            if ('/loader.php' !== $path) {
                $this->assertStringContainsString("'{$path}'", $loader);
            }
        }
    }
}
