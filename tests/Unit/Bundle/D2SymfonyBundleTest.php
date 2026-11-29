<?php

declare(strict_types=1);

namespace Aymericcucherousset\D2Symfony\Tests\Unit\Bundle;

use Aymericcucherousset\D2Symfony\Core\Diagram;
use Aymericcucherousset\D2Symfony\Core\Exception\RenderException;
use Aymericcucherousset\D2Symfony\D2SymfonyBundle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class D2SymfonyBundleTest extends TestCase
{
    public function testBundlePathIsPackageRoot(): void
    {
        $bundle = new D2SymfonyBundle();

        self::assertSame(\dirname(__DIR__, 3), $bundle->getPath());
    }

    public function testContainerExtensionAliasIsD2(): void
    {
        $extension = (new D2SymfonyBundle())->getContainerExtension();

        self::assertNotNull($extension);
        self::assertSame('d2', $extension->getAlias());
    }

    /**
     * The console timeout applies to the CLI (d2:render, cache:warmup, workers), the other one to web servers.
     *
     * @return iterable<string, array{string, float}>
     */
    public static function sapiProvider(): iterable
    {
        yield 'PHP-FPM' => ['fpm-fcgi', 0.2];
        yield 'Apache' => ['apache2handler', 0.2];
        yield 'FrankenPHP' => ['frankenphp', 0.2];
        yield 'console' => ['cli', 0.3];
        yield 'phpdbg' => ['phpdbg', 0.3];
    }

    #[DataProvider('sapiProvider')]
    public function testBinaryRendererTimeoutDependsOnTheSapi(string $sapi, float $expected): void
    {
        if ('\\' === \DIRECTORY_SEPARATOR) {
            self::markTestSkipped('The fake d2 binary is a POSIX shell script.');
        }

        $renderer = D2SymfonyBundle::createBinaryRenderer([\dirname(__DIR__, 2).'/Fixtures/bin/fake-d2-sleep'], 0.2, 0.3, 'hint', $sapi);

        $this->expectException(RenderException::class);
        $this->expectExceptionMessage(\sprintf('D2 rendering timed out after %s seconds.', $expected));

        $renderer->render(new Diagram('a -> b'));
    }

    #[DataProvider('sapiProvider')]
    public function testKrokiRendererTimeoutDependsOnTheSapi(string $sapi, float $expected): void
    {
        $response = new MockResponse('<svg></svg>');

        D2SymfonyBundle::createKrokiRenderer(new MockHttpClient($response), 'https://kroki.io', 0.2, 0.3, null, $sapi)->render(new Diagram('a -> b'));

        self::assertSame($expected, $response->getRequestOptions()['timeout']);
    }

    public function testRenderersUseTheTimeoutOfTheCurrentSapi(): void
    {
        $response = new MockResponse('<svg></svg>');

        D2SymfonyBundle::createKrokiRenderer(new MockHttpClient($response), 'https://kroki.io', 0.2, 0.3)->render(new Diagram('a -> b'));

        self::assertSame(\in_array(\PHP_SAPI, ['cli', 'phpdbg'], true) ? 0.3 : 0.2, $response->getRequestOptions()['timeout']);
    }
}
