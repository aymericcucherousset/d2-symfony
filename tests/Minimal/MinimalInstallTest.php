<?php

declare(strict_types=1);

namespace Aymericcucherousset\D2Symfony\Tests\Minimal;

use Aymericcucherousset\D2Symfony\Core\Diagram;
use Aymericcucherousset\D2Symfony\Core\Exception\BinaryNotFoundException;
use Aymericcucherousset\D2Symfony\Core\Renderer;
use Aymericcucherousset\D2Symfony\D2SymfonyBundle;
use Nyholm\BundleTest\TestKernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpKernel\KernelInterface;
use Twig\Environment;

/**
 * The bundle with its required dependencies only, plus FrameworkBundle and TwigBundle: the local
 * binary and Twig work, the features needing an optional dependency are left out or explain why.
 *
 * Runs in the "Minimal install" CI job, which removes symfony/console, symfony/http-client and the
 * other optional packages; skipped where they are installed.
 */
final class MinimalInstallTest extends KernelTestCase
{
    private const FAKE_D2 = __DIR__.'/../Fixtures/bin/fake-d2-echo';

    /** @var callable|null */
    private $initialExceptionHandler;

    protected function setUp(): void
    {
        if (class_exists(Command::class) || class_exists(HttpClient::class)) {
            self::markTestSkipped('symfony/console or symfony/http-client is installed: run by the "Minimal install" CI job.');
        }

        parent::setUp();

        $this->initialExceptionHandler = self::currentExceptionHandler();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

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
        // Keep d2.* services available to the test container even when nothing uses them, so that
        // has() tells whether they are registered.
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

    /**
     * @param array<string, mixed> $config
     */
    private static function bootWith(array $config): void
    {
        self::bootKernel(['config' => static function (TestKernel $kernel) use ($config): void {
            $kernel->addTestConfig(static function (ContainerBuilder $container) use ($config): void {
                $container->loadFromExtension('d2', $config);
            });
        }]);
    }

    public function testTwigRendersWithTheLocalBinary(): void
    {
        if ('\\' === \DIRECTORY_SEPARATOR) {
            self::markTestSkipped('The fake d2 binary is a POSIX shell script.');
        }

        self::bootWith(['binary' => ['path' => self::FAKE_D2]]);

        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        self::assertStringContainsString("stdin:a -> b\n", $twig->createTemplate("{{ 'a -> b'|d2 }}")->render());
    }

    public function testCommandsAreNotRegisteredWithoutTheConsole(): void
    {
        self::bootWith([]);
        $container = self::getContainer();

        self::assertTrue($container->has('d2.renderer'));
        self::assertFalse($container->has('d2.command.download'));
        self::assertFalse($container->has('d2.command.render'));
        self::assertFalse($container->has('d2.binary_downloader'));
    }

    public function testMissingBinaryDoesNotSuggestTheDownloadCommand(): void
    {
        self::bootWith(['binary' => ['path' => '/nonexistent/d2']]);

        $renderer = self::getContainer()->get(Renderer::class);
        self::assertInstanceOf(Renderer::class, $renderer);

        $this->expectException(BinaryNotFoundException::class);
        $this->expectExceptionMessage('Install d2 (https://d2lang.com/tour/install), or set "d2.binary.path".');

        $renderer->render(new Diagram('a -> b'));
    }

    public function testKrokiRequiresTheHttpClient(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The "kroki" renderer requires symfony/http-client. Try running "composer require symfony/http-client".');

        self::bootWith(['renderer' => 'chain']);
    }
}
