<?php

declare(strict_types=1);

namespace Aymericcucherousset\D2Symfony\Tests\Integration;

use Aymericcucherousset\D2Symfony\Core\BinaryRenderer;
use Aymericcucherousset\D2Symfony\Core\Diagram;
use Aymericcucherousset\D2Symfony\Core\Exception\RenderException;
use Aymericcucherousset\D2Symfony\Core\Exception\UnsafeSourceException;
use Aymericcucherousset\D2Symfony\Core\RenderOptions;
use Aymericcucherousset\D2Symfony\Core\Theme;
use Aymericcucherousset\D2Symfony\Twig\D2Runtime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Proves, with the real d2 binary, what each feature rejected for untrusted sources does
 * to a trusted one (depending on the d2 version), and that untrusted sources using it never reach d2.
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
     * The source, what it leaks or injects, what d2 v0.10.0 and later do with it: the same ("kept"),
     * refuse it ("rejected") or escape the markup ("escaped"), and the d2 version that introduced the
     * feature, if not v0.9.0. Untrusted sources are rejected anyway, since the bundle may run an older
     * d2 (d2.binary.path, the PATH) or Kroki, whose version is unknown.
     *
     * @return iterable<string, array{0: string, 1: string, 2: 'kept'|'rejected'|'escaped', 3?: string}>
     */
    public static function attackProvider(): iterable
    {
        $fixtures = realpath(self::FIXTURES);
        self::assertIsString($fixtures);
        $image = base64_encode((string) file_get_contents($fixtures.'/secret.png'));

        // The secret.d2 file is imported, so its labels end up in the SVG.
        yield 'import of a server file' => ["x: @{$fixtures}/secret", 'IMPORTED-SECRET', 'kept'];
        yield 'spread import of a server file' => ["x: {...@\"{$fixtures}/secret\"}", 'IMPORTED-SECRET', 'kept'];
        // A file used as an icon is embedded in the SVG, base64-encoded: any file before v0.10.0, images since.
        yield 'icon reading a server image' => ["a: {shape: image; icon: {$fixtures}/secret.png}", $image, 'kept'];
        yield 'icon hidden by an escape' => ["a: {shape: image; i\\con: {$fixtures}/secret.png}", $image, 'kept'];
        yield 'icon reading any server file' => ["a: {shape: image; icon: {$fixtures}/secret.txt}", base64_encode("FILE-SECRET\n"), 'rejected'];
        // Since v0.10.1, image shapes read their image like icons.
        yield 'image shape reading a server image' => ["a: {shape: image; shape.src: {$fixtures}/secret.png}", $image, 'kept', '0.10.1'];
        yield 'image shape reading any server file' => ["a: {shape: image; shape.src: {$fixtures}/secret.txt}", base64_encode("FILE-SECRET\n"), 'rejected', '0.10.1'];
        // The link is kept as is: clicking the shape runs the script.
        yield 'javascript link' => ['a: {link: "javascript:alert(1)"}', 'href="javascript:alert(1)"', 'rejected'];
        // Class names and SQL constraints are not escaped before v0.10.0: the script element is injected.
        yield 'class injection' => ['a: {class: "x\\"><script>alert(1)</script>"}', '<script>alert(1)</script>', 'escaped'];
        yield 'constraint injection' => ['t: {shape: sql_table; id: int {constraint: "</text><script>alert(1)</script>"}}', '<script>alert(1)</script>', 'escaped'];
    }

    /**
     * @param 'kept'|'rejected'|'escaped' $since010
     */
    #[DataProvider('attackProvider')]
    public function testWhatD2DoesWithTrustedSources(string $source, string $evidence, string $since010, string $introducedIn = '0.9.0'): void
    {
        $version = $this->renderer->getVersion();
        if (!$this->isAtLeast($version, $introducedIn)) {
            self::markTestSkipped(\sprintf('d2 %s does not have this feature, introduced in v%s.', $version, $introducedIn));
        }
        $behavior = $this->isAtLeast($version, '0.10.0') ? $since010 : 'kept';

        if ('rejected' === $behavior) {
            $this->expectException(RenderException::class);
        }

        $svg = $this->renderer->render(new Diagram($source));

        if ('kept' === $behavior) {
            self::assertStringContainsString($evidence, $svg, \sprintf('d2 %s', $version));
        } else {
            self::assertStringNotContainsString($evidence, $svg, \sprintf('d2 %s', $version));
        }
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

    private function isAtLeast(string $version, string $minimum): bool
    {
        return 1 === preg_match('/^v?(\d+\.\d+\.\d+)/', $version, $matches) && version_compare($matches[1], $minimum, '>=');
    }
}
