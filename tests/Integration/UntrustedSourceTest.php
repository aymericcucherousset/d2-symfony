<?php

declare(strict_types=1);

namespace Aymericcucherousset\D2Symfony\Tests\Integration;

use Aymericcucherousset\D2Symfony\Core\BinaryRenderer;
use Aymericcucherousset\D2Symfony\Core\Diagram;
use Aymericcucherousset\D2Symfony\Core\Exception\UnsafeSourceException;
use Aymericcucherousset\D2Symfony\Core\RenderOptions;
use Aymericcucherousset\D2Symfony\Core\Theme;
use Aymericcucherousset\D2Symfony\Twig\D2Runtime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Proves, with the real d2 binary, what each feature rejected for untrusted sources does
 * to a trusted one, and that untrusted sources using it never reach d2.
 */
final class UntrustedSourceTest extends TestCase
{
    use RequiresD2Binary;

    private const FIXTURES = __DIR__.'/../Fixtures/untrusted';

    private BinaryRenderer $renderer;

    protected function setUp(): void
    {
        self::requireD2Binary();

        $this->renderer = new BinaryRenderer();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function attackProvider(): iterable
    {
        $fixtures = realpath(self::FIXTURES);
        self::assertIsString($fixtures);

        // The secret.d2 file is imported, so its labels end up in the SVG.
        yield 'import of a server file' => ["x: @{$fixtures}/secret", 'IMPORTED-SECRET'];
        yield 'spread import of a server file' => ["x: {...@\"{$fixtures}/secret\"}", 'IMPORTED-SECRET'];
        // Any file used as an icon is embedded in the SVG, base64-encoded.
        yield 'icon reading a server file' => ["a: {shape: image; icon: {$fixtures}/secret.txt}", base64_encode("FILE-SECRET\n")];
        yield 'icon hidden by an escape' => ["a: {shape: image; i\\con: {$fixtures}/secret.txt}", base64_encode("FILE-SECRET\n")];
        // The link is kept as is: clicking the shape runs the script.
        yield 'javascript link' => ['a: {link: "javascript:alert(1)"}', 'href="javascript:alert(1)"'];
        // Class names and SQL constraints are not escaped: the script element is injected.
        yield 'class injection' => ['a: {class: "x\"><script>alert(1)</script>"}', '<script>alert(1)</script>'];
        yield 'constraint injection' => ['t: {shape: sql_table; id: int {constraint: "</text><script>alert(1)</script>"}}', '<script>alert(1)</script>'];
    }

    #[DataProvider('attackProvider')]
    public function testTrustedSourcesMayUseTheFeature(string $source, string $evidence): void
    {
        self::assertStringContainsString($evidence, $this->renderer->render(new Diagram($source)));
    }

    #[DataProvider('attackProvider')]
    public function testUntrustedSourcesCannotUseTheFeature(string $source): void
    {
        $this->expectException(UnsafeSourceException::class);

        $this->renderer->render(new Diagram($source, new RenderOptions(untrusted: true)));
    }

    public function testCommonDiagramsRenderFromUntrustedSources(): void
    {
        $source = <<<'D2'
            title: |md
              # Checkout **flow**
              See [the docs](https://example.com) or write to support@example.com
            |
            user: {shape: person; tooltip: "<b>hover</b>"}
            api: |go
              func main() { println("<script>") }
            |
            db: {
              shape: sql_table
              id: int
              email: varchar
            }
            user -> api: "POST /checkout" {style.animated: true}
            api -> db: '<script>alert(1)</script>'
            D2;

        $runtime = new D2Runtime($this->renderer, new RenderOptions(untrusted: true, darkTheme: Theme::DarkMauve, sketch: true));
        $svg = $runtime->render($source);

        self::assertStringStartsWith('<svg', $svg);
        self::assertStringContainsString('&lt;script&gt;', $svg);
    }
}
