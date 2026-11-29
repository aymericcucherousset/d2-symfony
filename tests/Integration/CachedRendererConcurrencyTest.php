<?php

declare(strict_types=1);

namespace Aymericcucherousset\D2Symfony\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Concurrent requests missing the same diagram, as separate PHP processes sharing a filesystem pool.
 */
final class CachedRendererConcurrencyTest extends TestCase
{
    private const PROCESSES = 5;

    private string $dir;

    protected function setUp(): void
    {
        if ('\\' === \DIRECTORY_SEPARATOR) {
            self::markTestSkipped('Symfony Cache does not lock on Windows.');
        }

        $this->dir = sys_get_temp_dir().'/d2-symfony-stampede-'.bin2hex(random_bytes(4));
        (new Filesystem())->mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        if (isset($this->dir)) {
            (new Filesystem())->remove($this->dir);
        }
    }

    public function testConcurrentMissesRunD2Once(): void
    {
        $calls = $this->dir.'/calls';
        $fixtures = \dirname(__DIR__).'/Fixtures';

        $processes = [];
        for ($i = 0; $i < self::PROCESSES; ++$i) {
            // Each call of the fake d2 takes 1 second: all processes miss the cache while the first one renders.
            $process = new Process([\PHP_BINARY, $fixtures.'/render-cached.php', $this->dir.'/cache', $fixtures.'/bin/fake-d2-slow'], null, ['D2_CALLS_FILE' => $calls]);
            $process->start();
            $processes[] = $process;
        }

        $outputs = [];
        foreach ($processes as $process) {
            $process->wait();
            self::assertTrue($process->isSuccessful(), $process->getErrorOutput());
            $outputs[] = $process->getOutput();
        }

        self::assertCount(1, array_unique($outputs), 'Every process gets the same SVG.');
        self::assertStringStartsWith('<svg>', $outputs[0]);

        $d2Calls = file($calls, \FILE_IGNORE_NEW_LINES);
        self::assertIsArray($d2Calls);
        self::assertCount(1, array_filter($d2Calls, static fn (string $args): bool => '--version' === $args), 'd2 --version runs once.');
        self::assertCount(1, array_filter($d2Calls, static fn (string $args): bool => '--version' !== $args), 'The diagram is rendered once.');
    }
}
