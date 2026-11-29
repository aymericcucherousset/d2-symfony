<?php

declare(strict_types=1);

namespace Aymericcucherousset\D2Symfony\Tests\Unit\Core;

use Aymericcucherousset\D2Symfony\Core\CachedRenderer;
use Aymericcucherousset\D2Symfony\Core\Diagram;
use Aymericcucherousset\D2Symfony\Core\Exception\InvalidArgumentException;
use Aymericcucherousset\D2Symfony\Core\Exception\RenderException;
use Aymericcucherousset\D2Symfony\Core\RenderOptions;
use Aymericcucherousset\D2Symfony\Tests\Fixtures\Psr6Pool;
use Aymericcucherousset\D2Symfony\Tests\Fixtures\SpyRenderer;
use Aymericcucherousset\D2Symfony\Tests\Fixtures\VersionedSpyRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class CachedRendererTest extends TestCase
{
    /**
     * Symfony Cache pools are read with Cache Contracts (get(), which locks), other pools with PSR-6.
     *
     * @return iterable<string, array{CacheItemPoolInterface}>
     */
    public static function poolProvider(): iterable
    {
        yield 'Cache Contracts' => [new ArrayAdapter()];
        yield 'PSR-6' => [new Psr6Pool()];
    }

    #[DataProvider('poolProvider')]
    public function testSecondIdenticalRenderDoesNotCallTheInnerRenderer(CacheItemPoolInterface $pool): void
    {
        $spy = new VersionedSpyRenderer();
        $renderer = new CachedRenderer($spy, $pool);

        $first = $renderer->render(new Diagram('a -> b'));
        $second = $renderer->render(new Diagram('a -> b'));

        self::assertSame($first, $second);
        self::assertSame(1, $spy->renderCalls);
    }

    #[DataProvider('poolProvider')]
    public function testCacheIsSharedBetweenInstancesUsingTheSamePool(CacheItemPoolInterface $pool): void
    {
        $spy = new VersionedSpyRenderer();

        (new CachedRenderer($spy, $pool))->render(new Diagram('a -> b'));
        (new CachedRenderer($spy, $pool))->render(new Diagram('a -> b'));

        self::assertSame(1, $spy->renderCalls);
        self::assertSame(1, $spy->versionCalls, 'The version is stored in the pool, not computed on every request.');
    }

    public function testDifferentSourceOrOptionsAreRenderedAgain(): void
    {
        $spy = new VersionedSpyRenderer();
        $renderer = new CachedRenderer($spy, new ArrayAdapter());

        $renderer->render(new Diagram('a -> b'));
        $renderer->render(new Diagram('a -> c'));
        $renderer->render(new Diagram('a -> b', new RenderOptions(sketch: true)));

        self::assertSame(3, $spy->renderCalls);
    }

    public function testEngineUpgradeInvalidatesCachedDiagrams(): void
    {
        $pool = new ArrayAdapter();
        $spy = new VersionedSpyRenderer('v1.0.0');

        (new CachedRenderer($spy, $pool))->render(new Diagram('a -> b'));

        // Simulate the expiry of the stored version after the engine was upgraded.
        $spy->version = 'v2.0.0';
        foreach (array_keys($pool->getValues()) as $key) {
            if (str_starts_with($key, 'd2.version.')) {
                $pool->deleteItem($key);
            }
        }

        $svg = (new CachedRenderer($spy, $pool))->render(new Diagram('a -> b'));

        self::assertSame(2, $spy->renderCalls);
        self::assertStringContainsString('v2.0.0', $svg);
    }

    #[DataProvider('poolProvider')]
    public function testFailedRendersAreNotCached(CacheItemPoolInterface $pool): void
    {
        $spy = new VersionedSpyRenderer();
        $spy->fail = true;
        $renderer = new CachedRenderer($spy, $pool);

        try {
            $renderer->render(new Diagram('a -> {'));
            self::fail('A RenderException was expected.');
        } catch (RenderException) {
        }

        $spy->fail = false;
        $renderer->render(new Diagram('a -> {'));

        self::assertSame(2, $spy->renderCalls);
    }

    #[DataProvider('poolProvider')]
    public function testCachedValuesOfAnotherTypeAreComputedAgain(CacheItemPoolInterface $pool): void
    {
        $spy = new VersionedSpyRenderer();
        (new CachedRenderer($spy, $pool))->render(new Diagram('a -> b'));

        // E.g. written by another version of the bundle, or by another application sharing the pool.
        $values = $pool instanceof Psr6Pool ? $pool->inner : $pool;
        self::assertInstanceOf(ArrayAdapter::class, $values);
        foreach (array_keys($values->getValues()) as $key) {
            $pool->save($pool->getItem($key)->set(str_starts_with($key, 'd2.svg.') ? '' : 42));
        }

        $renderer = new CachedRenderer($spy, $pool);
        $svg = $renderer->render(new Diagram('a -> b'));
        (new CachedRenderer($spy, $pool))->render(new Diagram('a -> b'));

        self::assertSame('<svg data-version="v1.0.0">a -> b</svg>', $svg);
        self::assertSame('v1.0.0', $renderer->getVersion());
        self::assertSame(2, $spy->renderCalls, 'The empty document is rendered again, then cached.');
        self::assertSame(2, $spy->versionCalls, 'The invalid version is computed again, then cached.');
    }

    #[DataProvider('poolProvider')]
    public function testVersionExpiresAfterItsTtl(CacheItemPoolInterface $pool): void
    {
        $spy = new VersionedSpyRenderer();
        (new CachedRenderer($spy, $pool, 1))->getVersion();
        (new CachedRenderer($spy, $pool, 1))->getVersion();
        self::assertSame(1, $spy->versionCalls);

        usleep(1_100_000);
        (new CachedRenderer($spy, $pool, 1))->getVersion();

        self::assertSame(2, $spy->versionCalls);
    }

    public function testRendererWithoutVersionIsCachedToo(): void
    {
        $spy = new SpyRenderer();
        $renderer = new CachedRenderer($spy, new ArrayAdapter());

        $renderer->render(new Diagram('a -> b'));
        $renderer->render(new Diagram('a -> b'));

        self::assertSame('', $renderer->getVersion());
        self::assertCount(1, $spy->diagrams);
    }

    public function testVersionIsTheInnerVersion(): void
    {
        self::assertSame('v3.1.4', (new CachedRenderer(new VersionedSpyRenderer('v3.1.4'), new ArrayAdapter()))->getVersion());
    }

    public function testVersionTtlMustBePositive(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CachedRenderer(new SpyRenderer(), new ArrayAdapter(), 0);
    }
}
