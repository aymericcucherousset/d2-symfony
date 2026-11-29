<?php

declare(strict_types=1);

namespace Aymericcucherousset\D2Symfony\Tests\Integration\Bundle;

use Aymericcucherousset\D2Symfony\CommonMark\D2CommonMarkExtension;
use Aymericcucherousset\D2Symfony\Core\BinaryRenderer;
use Aymericcucherousset\D2Symfony\Core\CachedRenderer;
use Aymericcucherousset\D2Symfony\Core\ChainRenderer;
use Aymericcucherousset\D2Symfony\Core\Diagram;
use Aymericcucherousset\D2Symfony\Core\Exception\BinaryNotFoundException;
use Aymericcucherousset\D2Symfony\Core\Exception\NoRendererAvailableException;
use Aymericcucherousset\D2Symfony\Core\Exception\UnsafeSourceException;
use Aymericcucherousset\D2Symfony\Core\KrokiRenderer;
use Aymericcucherousset\D2Symfony\Core\Renderer;
use Aymericcucherousset\D2Symfony\Core\RenderOptions;
use Aymericcucherousset\D2Symfony\D2SymfonyBundle;
use Aymericcucherousset\D2Symfony\Downloader\BinaryDownloader;
use Aymericcucherousset\D2Symfony\Profiler\D2DataCollector;
use Aymericcucherousset\D2Symfony\Profiler\TraceableBackendRenderer;
use Aymericcucherousset\D2Symfony\Profiler\TraceableRenderer;
use Aymericcucherousset\D2Symfony\Tests\Fixtures\Bundle\FakeKrokiClient;
use Aymericcucherousset\D2Symfony\Tests\Fixtures\Bundle\RendererConsumer;
use Aymericcucherousset\D2Symfony\Twig\D2Extension;
use Aymericcucherousset\D2Symfony\Twig\D2FileLoader;
use Nyholm\BundleTest\TestKernel;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Bundle\WebProfilerBundle\WebProfilerBundle;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\CacheWarmer\CacheWarmerAggregate;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;

final class D2SymfonyBundleKernelTest extends KernelTestCase
{
    private const FAKE_D2 = __DIR__.'/../../Fixtures/bin/fake-d2-echo';
    private const FAKE_D2_VERSION = __DIR__.'/../../Fixtures/bin/fake-d2-version';
    private const TEMPLATES = __DIR__.'/../../Fixtures/templates';

    /** @var callable|null */
    private $initialExceptionHandler;

    /** @var list<string> */
    private array $cleanup = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->initialExceptionHandler = self::currentExceptionHandler();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        (new Filesystem())->remove($this->cleanup);

        // FrameworkBundle::boot() registers Symfony's ErrorHandler as exception handler and older
        // versions (< 7) never remove it, which PHPUnit 11 reports as a risky test.
        for ($i = 0; $i < 10 && self::currentExceptionHandler() !== $this->initialExceptionHandler; ++$i) {
            restore_exception_handler();
        }
    }

    private static function currentExceptionHandler(): ?callable
    {
        $handler = set_exception_handler(null);
        restore_exception_handler();

        return $handler;
    }

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    /**
     * @param array<string, mixed> $options
     */
    protected static function createKernel(array $options = []): KernelInterface
    {
        $kernel = parent::createKernel($options);
        self::assertInstanceOf(TestKernel::class, $kernel);

        $kernel->addTestBundle(TwigBundle::class);
        $kernel->addTestBundle(D2SymfonyBundle::class);
        $kernel->addTestConfig(static function (ContainerBuilder $container): void {
            $container->register(RendererConsumer::class)->setAutowired(true)->setPublic(true);
            $container->register('test.kroki_client', HttpClientInterface::class)->setFactory([FakeKrokiClient::class, 'create']);
        });
        // Keep d2.* services available to the test container even when nothing uses them yet.
        $kernel->addTestCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                foreach ($container->getDefinitions() as $id => $definition) {
                    if (str_starts_with($id, 'd2.')) {
                        $definition->setPublic(true);
                    }
                }
            }
        });
        $kernel->handleOptions($options);

        return $kernel;
    }

    public function testRendererIsRegisteredWithDefaultConfiguration(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        self::assertInstanceOf(CachedRenderer::class, $container->get(Renderer::class));
        self::assertSame($container->get(Renderer::class), $container->get('d2.renderer'));
        self::assertInstanceOf(BinaryRenderer::class, $container->get('d2.renderer.binary'));
        self::assertInstanceOf(CacheItemPoolInterface::class, $container->get('cache.d2'));
        self::assertEquals(new RenderOptions(), $container->get('d2.default_options'));
        self::assertInstanceOf(BinaryRenderer::class, $container->get('d2.renderer.inner'));
        self::assertFalse($container->has('d2.renderer.kroki'));
        self::assertFalse($container->has('d2.renderer.chain'));
    }

    public function testKrokiRendererCanBeSelected(): void
    {
        self::bootKernel(['config' => static function (TestKernel $kernel): void {
            $kernel->addTestConfig(static function (ContainerBuilder $container): void {
                $container->loadFromExtension('d2', [
                    'renderer' => 'kroki',
                    'cache' => false,
                    'kroki' => ['base_url' => 'https://kroki.example.com/', 'http_client' => 'test.kroki_client'],
                ]);
            });
        }]);
        $container = self::getContainer();

        $renderer = $container->get(Renderer::class);
        self::assertInstanceOf(KrokiRenderer::class, $renderer);
        self::assertSame('<svg data-url="https://kroki.example.com/d2/svg">a -> b</svg>', $renderer->render(new Diagram('a -> b')));
    }

    public function testKrokiRendererWorksWithoutAConfiguredHttpClient(): void
    {
        self::bootKernel(['config' => static function (TestKernel $kernel): void {
            $kernel->addTestConfig(static function (ContainerBuilder $container): void {
                $container->loadFromExtension('d2', ['renderer' => 'kroki', 'kroki' => ['http_client' => 'missing.client']]);
            });
        }]);

        self::assertInstanceOf(HttpClientInterface::class, self::getContainer()->get('d2.kroki.http_client'));
        self::assertInstanceOf(KrokiRenderer::class, self::getContainer()->get('d2.renderer.kroki'));
    }

    public function testChainFallsBackToKrokiWhenTheBinaryIsMissing(): void
    {
        self::bootKernel(['config' => static function (TestKernel $kernel): void {
            $kernel->addTestConfig(static function (ContainerBuilder $container): void {
                $container->loadFromExtension('d2', [
                    'renderer' => 'chain',
                    'binary' => ['path' => '/nonexistent/d2'],
                    'kroki' => ['http_client' => 'test.kroki_client'],
                ]);
            });
        }]);
        $container = self::getContainer();

        $pool = $container->get('cache.d2');
        self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
        $pool->clear();

        self::assertInstanceOf(ChainRenderer::class, $container->get('d2.renderer.inner'));

        $renderer = $container->get(Renderer::class);
        self::assertInstanceOf(CachedRenderer::class, $renderer);
        self::assertSame('<svg data-url="https://kroki.io/d2/svg">a -> b</svg>', $renderer->render(new Diagram('a -> b')));
        self::assertSame('kroki:https://kroki.io', $renderer->getVersion());
    }

    public function testChainOrderIsConfigurable(): void
    {
        self::bootKernel(['config' => static function (TestKernel $kernel): void {
            $kernel->addTestConfig(static function (ContainerBuilder $container): void {
                $container->loadFromExtension('d2', [
                    'renderer' => 'chain',
                    'chain' => ['binary'],
                    'binary' => ['path' => '/nonexistent/d2'],
                    'cache' => false,
                ]);
            });
        }]);
        $container = self::getContainer();

        self::assertFalse($container->has('d2.renderer.kroki'));

        $renderer = $container->get(Renderer::class);
        self::assertInstanceOf(Renderer::class, $renderer);

        $this->expectException(NoRendererAvailableException::class);
        $this->expectExceptionMessage('Run "bin/console d2:download"');

        $renderer->render(new Diagram('a'));
    }

    public function testCacheCanBeDisabled(): void
    {
        self::bootKernel(['config' => static function (TestKernel $kernel): void {
            $kernel->addTestConfig(static function (ContainerBuilder $container): void {
                $container->loadFromExtension('d2', ['cache' => false]);
            });
        }]);

        self::assertInstanceOf(BinaryRenderer::class, self::getContainer()->get(Renderer::class));
    }

    public function testRenderedDiagramsAreCachedInTheD2Pool(): void
    {
        if ('\\' === \DIRECTORY_SEPARATOR) {
            self::markTestSkipped('The fake d2 binary is a POSIX shell script.');
        }

        self::bootKernel(['config' => static function (TestKernel $kernel): void {
            $kernel->addTestConfig(static function (ContainerBuilder $container): void {
                $container->loadFromExtension('d2', ['binary' => ['path' => self::FAKE_D2_VERSION]]);
            });
        }]);
        $container = self::getContainer();

        $pool = $container->get('cache.d2');
        self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
        $pool->clear();

        $renderer = $container->get(Renderer::class);
        self::assertInstanceOf(Renderer::class, $renderer);

        $callsFile = tempnam(sys_get_temp_dir(), 'd2-calls-');
        self::assertIsString($callsFile);
        // Symfony Process passes $_ENV (not putenv() values) to child processes.
        $_ENV['D2_CALLS_FILE'] = $callsFile;

        try {
            $svg = $renderer->render(new Diagram('a -> b'));
            self::assertSame($svg, $renderer->render(new Diagram('a -> b')));

            // One call for the version, one for the first render; the second render is a cache hit.
            self::assertSame(['--version', '- -'], file($callsFile, \FILE_IGNORE_NEW_LINES));
        } finally {
            unset($_ENV['D2_CALLS_FILE']);
            unlink($callsFile);
        }
    }

    public function testRendererCanBeAutowired(): void
    {
        self::bootKernel();

        $consumer = self::getContainer()->get(RendererConsumer::class);

        self::assertInstanceOf(RendererConsumer::class, $consumer);
        self::assertInstanceOf(CachedRenderer::class, $consumer->renderer);
    }

    public function testConfigurationIsAppliedToServices(): void
    {
        if ('\\' === \DIRECTORY_SEPARATOR) {
            self::markTestSkipped('The fake d2 binary is a POSIX shell script.');
        }

        self::bootKernel(['config' => static function (TestKernel $kernel): void {
            $kernel->addTestConfig(static function (ContainerBuilder $container): void {
                $container->loadFromExtension('d2', [
                    'binary' => ['path' => self::FAKE_D2],
                    'timeout' => 5,
                    'defaults' => [
                        'theme' => 200,
                        'dark_theme' => 201,
                        'layout' => 'elk',
                        'pad' => 10,
                        'sketch' => true,
                        'center' => true,
                        'scale' => 1,
                        'font_bold' => '/fonts/bold.ttf',
                    ],
                ]);
            });
        }]);
        $container = self::getContainer();

        $renderer = $container->get(Renderer::class);
        self::assertInstanceOf(Renderer::class, $renderer);
        self::assertStringContainsString("stdin:a -> b\n", $renderer->render(new Diagram('a -> b')));

        self::assertEquals(
            new RenderOptions(theme: 200, layout: 'elk', pad: 10, sketch: true, darkTheme: 201, center: true, scale: 1.0, fontBold: '/fonts/bold.ttf'),
            $container->get('d2.default_options'),
        );
    }

    public function testConsoleTimeoutAppliesInTheConsole(): void
    {
        if ('\\' === \DIRECTORY_SEPARATOR) {
            self::markTestSkipped('The fake d2 binary is a POSIX shell script.');
        }

        self::bootKernel(['config' => static function (TestKernel $kernel): void {
            $kernel->addTestConfig(static function (ContainerBuilder $container): void {
                $container->loadFromExtension('d2', [
                    'binary' => ['path' => \dirname(self::FAKE_D2).'/fake-d2-sleep'],
                    'timeout' => 30,
                    'console_timeout' => 0.2,
                    'cache' => false,
                ]);
            });
        }]);

        $renderer = self::getContainer()->get(Renderer::class);
        self::assertInstanceOf(Renderer::class, $renderer);

        $this->expectExceptionMessage('D2 rendering timed out after 0.2 seconds.');

        $renderer->render(new Diagram('a -> b'));
    }

    public function testInvalidConfigurationPreventsBoot(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        self::bootKernel(['config' => static function (TestKernel $kernel): void {
            $kernel->addTestConfig(static function (ContainerBuilder $container): void {
                $container->loadFromExtension('d2', ['defaults' => ['layout' => 'elk; rm -rf /']]);
            });
        }]);
    }

    public function testTwigFilterRendersSvgThroughConfiguredServices(): void
    {
        if ('\\' === \DIRECTORY_SEPARATOR) {
            self::markTestSkipped('The fake d2 binary is a POSIX shell script.');
        }

        self::bootKernel(['config' => static function (TestKernel $kernel): void {
            $kernel->addTestConfig(static function (ContainerBuilder $container): void {
                $container->loadFromExtension('d2', [
                    'binary' => ['path' => self::FAKE_D2],
                    'defaults' => ['theme' => 200],
                ]);
            });
        }]);

        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $output = $twig->createTemplate("<main>{{ 'a -> b'|d2({ sketch: true }) }}</main>")->render();

        self::assertStringStartsWith('<main><svg>', $output);
        self::assertStringContainsString("arg:--theme=200\narg:--sketch\n", $output);
        self::assertStringContainsString("stdin:a -> b\n", $output);
    }

    public function testTwigTagRendersSvgThroughConfiguredServices(): void
    {
        if ('\\' === \DIRECTORY_SEPARATOR) {
            self::markTestSkipped('The fake d2 binary is a POSIX shell script.');
        }

        self::bootKernel(['config' => static function (TestKernel $kernel): void {
            $kernel->addTestConfig(static function (ContainerBuilder $container): void {
                $container->loadFromExtension('d2', ['binary' => ['path' => self::FAKE_D2], 'cache' => false]);
            });
        }]);

        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $output = $twig->createTemplate("<main>{% d2 with { layout: 'elk' } %}user -> {{ target }}{% endd2 %}</main>")->render(['target' => 'app']);

        self::assertStringStartsWith('<main><svg>', $output);
        self::assertStringContainsString("arg:--layout=elk\n", $output);
        self::assertStringContainsString("stdin:user -> app\n", $output);
    }

    public function testMarkdownD2CodeBlocksAreRenderedByTheMarkdownToHtmlFilter(): void
    {
        if ('\\' === \DIRECTORY_SEPARATOR) {
            self::markTestSkipped('The fake d2 binary is a POSIX shell script.');
        }

        self::bootKernel(['config' => static function (TestKernel $kernel): void {
            $kernel->addTestBundle(TwigExtraBundle::class);
            $kernel->addTestConfig(static function (ContainerBuilder $container): void {
                $container->loadFromExtension('d2', [
                    'binary' => ['path' => self::FAKE_D2],
                    'cache' => false,
                    'defaults' => ['theme' => 200],
                ]);
            });
        }]);

        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $output = $twig->createTemplate('{{ markdown|markdown_to_html }}')->render([
            'markdown' => "# Flow\n\n```d2\nuser -> app\n```\n\n```php\necho 1;\n```\n",
        ]);

        self::assertStringStartsWith("<h1>Flow</h1>\n<svg>\narg:--theme=200\n", $output);
        self::assertStringContainsString("stdin:user -> app\n", $output);
        self::assertStringContainsString('<pre><code class="language-php">echo 1;', $output);
    }

    public function testMarkdownCanBeUntrustedAlone(): void
    {
        if ('\\' === \DIRECTORY_SEPARATOR) {
            self::markTestSkipped('The fake d2 binary is a POSIX shell script.');
        }

        self::bootKernel(['config' => static function (TestKernel $kernel): void {
            $kernel->addTestBundle(TwigExtraBundle::class);
            $kernel->addTestConfig(static function (ContainerBuilder $container): void {
                $container->loadFromExtension('d2', [
                    'binary' => ['path' => self::FAKE_D2],
                    'cache' => false,
                    'defaults' => ['theme' => 200],
                    'markdown' => ['untrusted' => true],
                ]);
            });
        }]);
        $container = self::getContainer();
        $twig = $container->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        // Templates stay trusted.
        self::assertEquals(new RenderOptions(theme: 200), $container->get('d2.default_options'));
        self::assertStringContainsString('stdin:x: @shared', $twig->createTemplate("{{ 'x: @shared'|d2 }}")->render());

        try {
            $twig->createTemplate('{{ comment|markdown_to_html }}')->render(['comment' => "```d2\nx: @secret\n```\n"]);
            self::fail('A Twig RuntimeError was expected.');
        } catch (RuntimeError $e) {
            self::assertInstanceOf(UnsafeSourceException::class, $e->getPrevious());
        }

        // The other default options still apply to Markdown.
        $output = $twig->createTemplate('{{ comment|markdown_to_html }}')->render(['comment' => "```d2\nuser -> app\n```\n"]);
        self::assertStringContainsString("arg:--theme=200\n", $output);
    }

    public function testEverySourceCanBeUntrusted(): void
    {
        self::bootKernel(['config' => static function (TestKernel $kernel): void {
            $kernel->addTestConfig(static function (ContainerBuilder $container): void {
                $container->loadFromExtension('d2', ['defaults' => ['untrusted' => true]]);
            });
        }]);

        self::assertEquals(new RenderOptions(untrusted: true), self::getContainer()->get('d2.default_options'));
    }

    public function testCommonMarkExtensionCanBeAutowired(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        self::assertInstanceOf(D2CommonMarkExtension::class, $container->get('d2.commonmark.extension'));
        self::assertSame($container->get('d2.commonmark.extension'), $container->get(D2CommonMarkExtension::class));
    }

    public function testTwigFileFunctionRendersFileFromConfiguredRootDirectory(): void
    {
        if ('\\' === \DIRECTORY_SEPARATOR) {
            self::markTestSkipped('The fake d2 binary is a POSIX shell script.');
        }

        self::bootKernel(['config' => static function (TestKernel $kernel): void {
            $kernel->addTestConfig(static function (ContainerBuilder $container): void {
                $container->loadFromExtension('d2', [
                    'binary' => ['path' => self::FAKE_D2],
                    'cache' => false,
                    'twig' => ['root_dir' => __DIR__.'/../../Fixtures/diagrams'],
                ]);
            });
        }]);

        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $output = $twig->createTemplate("<main>{{ d2_file('nested/flow.d2', { layout: 'elk' }) }}</main>")->render();

        self::assertStringStartsWith('<main><svg>', $output);
        self::assertStringContainsString("arg:--layout=elk\n", $output);
        self::assertStringContainsString("stdin:a -> b\n", $output);
    }

    public function testTwigFileRootDirectoryDefaultsToProjectDirectory(): void
    {
        self::bootKernel();

        $loader = self::getContainer()->get('d2.twig.file_loader');
        self::assertInstanceOf(D2FileLoader::class, $loader);
        $projectDir = self::getContainer()->getParameter('kernel.project_dir');
        self::assertIsString($projectDir);
        self::assertSame(rtrim($projectDir, '/'), $loader->getRootDir());
    }

    public function testStaticDiagramsNeverCallTheBinaryAfterWarmupInProduction(): void
    {
        if ('\\' === \DIRECTORY_SEPARATOR) {
            self::markTestSkipped('The fake d2 binary is a POSIX shell script.');
        }

        self::bootKernel(['debug' => false, 'config' => static function (TestKernel $kernel): void {
            $kernel->addTestConfig(static function (ContainerBuilder $container): void {
                $container->loadFromExtension('d2', ['binary' => ['path' => self::FAKE_D2_VERSION]]);
                $container->loadFromExtension('twig', ['default_path' => self::TEMPLATES]);
            });
        }]);
        $container = self::getContainer();

        // Same as bin/console cache:warmup: optional warmers (like Twig templates) included.
        $warmer = $container->get('cache_warmer');
        self::assertInstanceOf(CacheWarmerAggregate::class, $warmer);
        $warmer->enableOptionalWarmers();
        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        $warmer->warmUp($kernel->getCacheDir(), $kernel->getBuildDir());

        $pool = $container->get('cache.d2');
        self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
        $pool->clear();

        $twig = $container->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $callsFile = tempnam(sys_get_temp_dir(), 'd2-calls-');
        self::assertIsString($callsFile);
        // Symfony Process passes $_ENV (not putenv() values) to child processes.
        $_ENV['D2_CALLS_FILE'] = $callsFile;

        try {
            for ($i = 0; $i < 3; ++$i) {
                self::assertStringContainsString('<svg>--sketch - -</svg>', $twig->render('static.html.twig'));
            }

            self::assertSame('', file_get_contents($callsFile), 'The d2 binary must not be called after warmup.');
        } finally {
            unset($_ENV['D2_CALLS_FILE']);
            unlink($callsFile);
        }
    }

    public function testStaticDiagramsAreNotPrerenderedInDebug(): void
    {
        self::bootKernel(['debug' => true]);

        $extension = self::getContainer()->get('d2.twig.extension');
        self::assertInstanceOf(D2Extension::class, $extension);
        self::assertSame([], $extension->getNodeVisitors());
    }

    public function testDownloadCommandIsRegistered(): void
    {
        $kernel = self::bootKernel();

        $application = new Application($kernel);

        self::assertTrue($application->has('d2:download'));
        self::assertTrue($application->has('d2:render'));
        self::assertInstanceOf(BinaryDownloader::class, self::getContainer()->get('d2.binary_downloader'));
    }

    public function testRenderCommandUsesTheConfiguredRendererAndDefaults(): void
    {
        if ('\\' === \DIRECTORY_SEPARATOR) {
            self::markTestSkipped('The fake d2 binary is a POSIX shell script.');
        }

        $kernel = self::bootKernel(['config' => static function (TestKernel $kernel): void {
            $kernel->addTestConfig(static function (ContainerBuilder $container): void {
                $container->loadFromExtension('d2', [
                    'binary' => ['path' => self::FAKE_D2],
                    'cache' => false,
                    'defaults' => ['theme' => 200],
                ]);
            });
        }]);

        $input = sys_get_temp_dir().'/d2-render-'.bin2hex(random_bytes(6)).'.d2';
        file_put_contents($input, 'a -> b');

        try {
            $tester = new CommandTester((new Application($kernel))->find('d2:render'));

            self::assertSame(Command::SUCCESS, $tester->execute(['input' => $input, '--layout' => 'elk', '--sketch' => true]));
        } finally {
            unlink($input);
        }

        self::assertStringContainsString("arg:--theme=200\narg:--layout=elk\narg:--sketch\n", $tester->getDisplay());
        self::assertStringContainsString('stdin:a -> b', $tester->getDisplay());
    }

    public function testDownloadedBinaryIsUsedWhenNoPathIsConfigured(): void
    {
        $installDir = $this->installFakeBinary();

        self::bootKernel(['config' => static function (TestKernel $kernel) use ($installDir): void {
            $kernel->addTestConfig(static function (ContainerBuilder $container) use ($installDir): void {
                $container->loadFromExtension('d2', ['binary' => ['install_dir' => $installDir], 'cache' => false]);
            });
        }]);

        $renderer = self::getContainer()->get(Renderer::class);
        self::assertInstanceOf(Renderer::class, $renderer);

        // fake-d2-version answers "<svg>- -</svg>", unlike any real d2 binary from the PATH.
        self::assertSame("<svg>- -</svg>\n", $renderer->render(new Diagram('a')));
    }

    public function testExplicitBinaryPathTakesPrecedenceOverTheDownloadedBinary(): void
    {
        $installDir = $this->installFakeBinary();

        self::bootKernel(['config' => static function (TestKernel $kernel) use ($installDir): void {
            $kernel->addTestConfig(static function (ContainerBuilder $container) use ($installDir): void {
                $container->loadFromExtension('d2', ['binary' => ['install_dir' => $installDir, 'path' => self::FAKE_D2], 'cache' => false]);
            });
        }]);

        $renderer = self::getContainer()->get(Renderer::class);
        self::assertInstanceOf(Renderer::class, $renderer);

        self::assertStringContainsString('stdin:a', $renderer->render(new Diagram('a')));
    }

    public function testMissingBinarySuggestsTheDownloadCommand(): void
    {
        self::bootKernel(['config' => static function (TestKernel $kernel): void {
            $kernel->addTestConfig(static function (ContainerBuilder $container): void {
                $container->loadFromExtension('d2', ['binary' => ['path' => '/nonexistent/d2'], 'cache' => false]);
            });
        }]);

        $renderer = self::getContainer()->get(Renderer::class);
        self::assertInstanceOf(Renderer::class, $renderer);

        $this->expectException(BinaryNotFoundException::class);
        $this->expectExceptionMessage('Run "bin/console d2:download" to install it, or set "d2.binary.path".');

        $renderer->render(new Diagram('a'));
    }

    public function testProfilerServicesAreNotRegisteredWhenTheProfilerIsDisabled(): void
    {
        self::bootKernel(['debug' => true]);
        $container = self::getContainer();

        self::assertFalse($container->has('d2.profiler.data_collector'));
        self::assertFalse($container->has('d2.profiler.tracer'));
        self::assertInstanceOf(CachedRenderer::class, $container->get(Renderer::class));
        self::assertInstanceOf(BinaryRenderer::class, $container->get('d2.renderer.binary'));
    }

    public function testProfilerServicesAreNotRegisteredWithoutDebug(): void
    {
        self::bootKernel(['debug' => false, 'config' => self::enableProfiler(...)]);
        $container = self::getContainer();

        self::assertFalse($container->has('d2.profiler.data_collector'));
        self::assertInstanceOf(CachedRenderer::class, $container->get(Renderer::class));
    }

    public function testRendersAreCollectedForTheProfiler(): void
    {
        self::bootKernel(['debug' => true, 'config' => static function (TestKernel $kernel): void {
            self::enableProfiler($kernel);
            $kernel->addTestConfig(static function (ContainerBuilder $container): void {
                $container->loadFromExtension('d2', [
                    'renderer' => 'chain',
                    'binary' => ['path' => '/nonexistent/d2'],
                    'kroki' => ['http_client' => 'test.kroki_client'],
                ]);
            });
        }]);
        $container = self::getContainer();

        $pool = $container->get('cache.d2');
        self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
        $pool->clear();

        $renderer = $container->get(Renderer::class);
        self::assertInstanceOf(TraceableRenderer::class, $renderer);
        self::assertSame($renderer, $container->get('d2.renderer'));
        self::assertInstanceOf(TraceableBackendRenderer::class, $container->get('d2.renderer.binary'));
        self::assertInstanceOf(TraceableBackendRenderer::class, $container->get('d2.renderer.kroki'));
        self::assertSame('kroki:https://kroki.io', $renderer->getVersion());

        $renderer->render(new Diagram('a -> b'));
        $renderer->render(new Diagram('a -> b'));

        $collector = $container->get('d2.profiler.data_collector');
        self::assertInstanceOf(D2DataCollector::class, $collector);
        $collector->lateCollect();

        self::assertSame(2, $collector->getRenderCount());
        self::assertSame(1, $collector->getCacheMisses());
        self::assertSame(1, $collector->getCacheHits());
        self::assertSame(['kroki' => 1], $collector->getRenderers());
        self::assertSame(['unavailable', 'success'], array_column($collector->getRenders()[0]['attempts'], 'status'));
    }

    public function testProfilerPanelRendersCollectedDiagrams(): void
    {
        self::bootKernel(['debug' => true, 'config' => static function (TestKernel $kernel): void {
            self::enableProfiler($kernel);
            $kernel->addTestBundle(WebProfilerBundle::class);
            $kernel->addTestConfig(static function (ContainerBuilder $container): void {
                $container->loadFromExtension('d2', ['binary' => ['path' => self::FAKE_D2], 'cache' => false]);
            });
        }]);
        $container = self::getContainer();

        $renderer = $container->get(Renderer::class);
        self::assertInstanceOf(Renderer::class, $renderer);
        $renderer->render(new Diagram("x -> y\n# <script>", new RenderOptions(theme: 3)));

        $collector = $container->get('d2.profiler.data_collector');
        self::assertInstanceOf(D2DataCollector::class, $collector);
        $collector->lateCollect();

        $twig = $container->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        $template = $twig->load('@D2Symfony/Collector/d2.html.twig');

        $panel = $template->renderBlock('panel', ['collector' => $collector]);
        self::assertStringContainsString('<img src="data:image/svg+xml;base64,', $panel);
        self::assertStringContainsString('<summary>D2 source</summary>', $panel);
        self::assertStringContainsString("x -&gt; y\n# &lt;script&gt;", $panel);
        self::assertStringContainsString('<code>theme=3</code>', $panel);
        self::assertStringContainsString('<span class="badge">binary</span>', $panel);

        $menu = $template->renderBlock('menu', ['collector' => $collector]);
        self::assertStringContainsString('<strong>D2</strong>', $menu);
    }

    private static function enableProfiler(TestKernel $kernel): void
    {
        $kernel->addTestConfig(static function (ContainerBuilder $container): void {
            $container->loadFromExtension('framework', ['profiler' => ['enabled' => true, 'collect' => false]]);
        });
    }

    /**
     * Installs fake-d2-version where d2:download would put the default d2 version, and returns the install directory.
     */
    private function installFakeBinary(): string
    {
        if ('\\' === \DIRECTORY_SEPARATOR) {
            self::markTestSkipped('The fake d2 binary is a POSIX shell script.');
        }

        $installDir = sys_get_temp_dir().'/d2-install-'.bin2hex(random_bytes(6));
        mkdir($installDir.'/'.BinaryDownloader::DEFAULT_VERSION, 0o777, true);
        copy(self::FAKE_D2_VERSION, $installDir.'/'.BinaryDownloader::DEFAULT_VERSION.'/d2');
        chmod($installDir.'/'.BinaryDownloader::DEFAULT_VERSION.'/d2', 0o755);
        $this->cleanup[] = $installDir;

        return $installDir;
    }
}
