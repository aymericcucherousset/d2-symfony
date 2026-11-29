<?php

declare(strict_types=1);

namespace Aymericcucherousset\D2Symfony\Core;

use Aymericcucherousset\D2Symfony\Core\Exception\InvalidArgumentException;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Caches the documents (SVG, PNG, PDF) produced by another renderer in a PSR-6 pool.
 *
 * The cache key is built from the diagram fingerprint (source and options, format included) and the
 * version of the rendering engine, so diagrams are rendered again after an upgrade.
 * Failed renders are never cached.
 *
 * When the pool implements Symfony Cache Contracts ({@see CacheInterface}, like the pools of
 * symfony/cache), concurrent requests missing the same diagram render it once: the others wait
 * for the first render and read its result. The lock is local to the server. With any other
 * PSR-6 pool, each of them renders the diagram.
 */
final class CachedRenderer implements VersionAwareRenderer
{
    private const SVG_KEY_PREFIX = 'd2.svg.';
    private const VERSION_KEY_PREFIX = 'd2.version.';

    private ?string $version = null;

    /**
     * @param int $versionTtl how long (in seconds) the engine version is kept in the pool, so it is not
     *                        computed again on every request; an upgrade is picked up after this delay
     *                        or when the pool is cleared
     */
    public function __construct(
        private readonly Renderer $inner,
        private readonly CacheItemPoolInterface $cache,
        private readonly int $versionTtl = 300,
    ) {
        if ($versionTtl <= 0) {
            throw new InvalidArgumentException(\sprintf('The version TTL must be greater than 0, %d given.', $versionTtl));
        }
    }

    public function render(Diagram $diagram): string
    {
        $key = self::SVG_KEY_PREFIX.hash('sha256', $diagram->fingerprint()."\0".$this->getVersion());

        $svg = $this->fetch($key, fn (): string => $this->inner->render($diagram), allowEmpty: false);
        \assert('' !== $svg);

        return $svg;
    }

    /**
     * Returns the version of the decorated renderer, or an empty string when it does not expose one.
     */
    public function getVersion(): string
    {
        if (null !== $this->version) {
            return $this->version;
        }

        $inner = $this->inner;
        if (!$inner instanceof VersionAwareRenderer) {
            return $this->version = '';
        }

        $key = self::VERSION_KEY_PREFIX.hash('xxh128', $inner::class);

        return $this->version = $this->fetch($key, static fn (): string => $inner->getVersion(), allowEmpty: true, ttl: $this->versionTtl);
    }

    /**
     * Returns the cached value of a key, or computes and caches it. A cached value that is not
     * a string, or an empty one when $allowEmpty is false, is computed again, like a miss.
     *
     * @param \Closure(): string $compute
     */
    private function fetch(string $key, \Closure $compute, bool $allowEmpty, ?int $ttl = null): string
    {
        if ($this->cache instanceof CacheInterface) {
            $callback = static function (ItemInterface $item) use ($compute, $ttl): string {
                if (null !== $ttl) {
                    $item->expiresAfter($ttl);
                }

                return $compute();
            };

            // On a miss, get() computes the value under a lock: concurrent misses of the same key
            // wait for it and read the cached value, instead of computing it too.
            /** @var mixed $value what the pool holds, which may not come from $callback */
            $value = $this->cache->get($key, $callback);
            if (self::isValid($value, $allowEmpty)) {
                return $value;
            }

            // INF forces the computation, still under the lock.
            return $this->cache->get($key, $callback, \INF);
        }

        $item = $this->cache->getItem($key);
        $value = $item->isHit() ? $item->get() : null;
        if (self::isValid($value, $allowEmpty)) {
            return $value;
        }

        $value = $compute();
        if (null !== $ttl) {
            $item->expiresAfter($ttl);
        }
        $this->cache->save($item->set($value));

        return $value;
    }

    /**
     * @phpstan-assert-if-true string $value
     */
    private static function isValid(mixed $value, bool $allowEmpty): bool
    {
        return \is_string($value) && ($allowEmpty || '' !== $value);
    }
}
