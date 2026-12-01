<?php

declare(strict_types=1);

namespace Aymericcucherousset\D2Symfony\Tests\Unit\Core;

use Aymericcucherousset\D2Symfony\Core\Exception\UnsafeSourceException;
use Aymericcucherousset\D2Symfony\Core\UntrustedSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * The sources below were checked against d2 v0.9.0, v0.10.0 and v0.10.1: each rejected one reads a file,
 * makes a request or injects markup when rendered by one of them.
 */
final class UntrustedSourceTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unsafeSourceProvider(): iterable
    {
        // Imports read .d2 files anywhere on the server (relative to the working directory, or absolute).
        yield 'import' => ['x: @secret', 'imports ("@file") are not allowed in untrusted sources'];
        yield 'absolute import' => ['x: @/etc/app/secret', 'imports ("@file") are not allowed in untrusted sources'];
        yield 'parent import' => ['x: @../config/secret', 'imports ("@file") are not allowed in untrusted sources'];
        yield 'import without space' => ['x:@secret', 'imports ("@file") are not allowed in untrusted sources'];
        yield 'quoted import' => ['x: @"secret"', 'imports ("@file") are not allowed in untrusted sources'];
        yield 'single-quoted import' => ["x: @'secret'", 'imports ("@file") are not allowed in untrusted sources'];
        yield 'spread import' => ['...@secret', 'imports ("@file") are not allowed in untrusted sources'];
        yield 'spread import in a map' => ['x: {...@"secret"}', 'imports ("@file") are not allowed in untrusted sources'];
        yield 'import in an array' => ['x: [ok; @secret]', 'imports ("@file") are not allowed in untrusted sources'];
        yield 'escaped import' => ['x: \@secret', 'imports ("@file") are not allowed in untrusted sources'];

        // Icons embed local files as base64, or download URLs (SSRF).
        yield 'icon' => ['a.icon: /etc/passwd', 'the "icon" keyword is not allowed in untrusted sources'];
        yield 'icon in a map' => ['a: {shape: image; icon: ./.env}', 'the "icon" keyword is not allowed in untrusted sources'];
        yield 'remote icon' => ['a.icon: http://169.254.169.254/latest/meta-data/', 'the "icon" keyword is not allowed in untrusted sources'];
        yield 'icon glob' => ["*.icon: /etc/passwd\na.shape: image", 'the "icon" keyword is not allowed in untrusted sources'];
        yield 'escaped icon' => ['a: {i\con: /etc/passwd; shape: image}', 'the "icon" keyword is not allowed in untrusted sources'];
        yield 'icon split by an escaped line break' => ["a: {ic\\\non: /etc/passwd; shape: image}", 'the "icon" keyword is not allowed in untrusted sources'];
        yield 'icon with spaces before the colon' => ['a: {icon   : x}', 'the "icon" keyword is not allowed in untrusted sources'];
        yield 'icon with a non-breaking space' => ["a: {icon\u{a0}: x}", 'the "icon" keyword is not allowed in untrusted sources'];
        yield 'icon in a class' => ['classes: {c: {icon: /etc/passwd}}', 'the "icon" keyword is not allowed in untrusted sources'];
        // d2 v0.10.0 and later ignore the case of unquoted keywords.
        yield 'uppercase icon' => ['a: {shape: image; ICON: /etc/passwd}', 'the "icon" keyword is not allowed in untrusted sources'];
        yield 'capitalized link' => ['a: {Link: "javascript:alert(1)"}', 'the "link" keyword is not allowed in untrusted sources'];

        // Image shapes embed local images as base64, or download URLs, like icons (d2 v0.10.1 and later).
        yield 'image source' => ['a: {shape: image; shape.src: /app/public/secret.png}', 'the "src" keyword is not allowed in untrusted sources'];
        yield 'dotted image source' => ["a.shape: image\na.shape.src: http://169.254.169.254/latest/meta-data/", 'the "src" keyword is not allowed in untrusted sources'];
        yield 'image source in a map' => ["a.shape: image\na.shape: {src: /app/public/secret.png}", 'the "src" keyword is not allowed in untrusted sources'];
        yield 'image source with spaces' => ['a: {shape: image; shape . src : x}', 'the "src" keyword is not allowed in untrusted sources'];
        yield 'uppercase image source' => ['a: {shape: image; shape.SRC: x}', 'the "src" keyword is not allowed in untrusted sources'];
        yield 'escaped image source' => ['a: {shape: image; shape.s\\rc: x}', 'the "src" keyword is not allowed in untrusted sources'];
        yield 'image source glob' => ["*.shape.src: x\na.shape: image", 'the "src" keyword is not allowed in untrusted sources'];
        yield 'image source in a class' => ["classes: {c: {shape: image; shape.src: x}}\na.class: c", 'the "src" keyword is not allowed in untrusted sources'];

        // Links keep their scheme: "javascript:" runs in the page.
        yield 'link' => ['a.link: "javascript:alert(1)"', 'the "link" keyword is not allowed in untrusted sources'];
        yield 'link in a map' => ['a: {link: javascript:alert(1)}', 'the "link" keyword is not allowed in untrusted sources'];
        yield 'link from a variable' => ["vars: {u: \"javascript:alert(1)\"}\na.link: \${u}", 'the "link" keyword is not allowed in untrusted sources'];
        yield 'escaped link' => ['a: {l\ink: "javascript:alert(1)"}', 'the "link" keyword is not allowed in untrusted sources'];
        yield 'uppercase link' => ['a.LINK: x', 'the "link" keyword is not allowed in untrusted sources'];
        yield 'link in a class' => ["classes: {c: {link: \"javascript:alert(1)\"}}\na.class: c", 'the "link" keyword is not allowed in untrusted sources'];

        // Class names and SQL constraints are written in the SVG without escaping.
        yield 'class' => ['a: {class: "x\"><script>alert(1)</script>"}', 'the "class" keyword is not allowed in untrusted sources'];
        yield 'class on an edge' => ['a -> b: {class: x}', 'the "class" keyword is not allowed in untrusted sources'];
        yield 'constraint' => ['t: {shape: sql_table; id: int {constraint: "</text><script>alert(1)</script>"}}', 'the "constraint" keyword is not allowed in untrusted sources'];
    }

    #[DataProvider('unsafeSourceProvider')]
    public function testUnsafeSourcesAreRejected(string $source, string $message): void
    {
        $this->expectException(UnsafeSourceException::class);
        $this->expectExceptionMessage($message);

        UntrustedSource::check($source);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function safeSourceProvider(): iterable
    {
        yield 'shapes and edges' => ["a -> b: checkout\nb -> c"];
        yield 'styles' => ['a: {shape: cylinder; style.fill: "#f0ff3a"; style.stroke-dash: 3}'];
        yield 'tooltip' => ['a: {tooltip: "<img src=x onerror=alert(1)>"}'];
        yield 'email address' => ['support: support@example.com'];
        yield 'quoted at sign' => ['x: "@user"'];
        yield 'single-quoted at sign' => ["x: '@user'"];
        yield 'quoted key' => ['"@user": hi'];
        yield 'classes without usage' => ['classes: {c: {style.fill: red}}'];
        yield 'words containing keywords' => ['links: 3 hyperlinks; icons -> classes; my-icon: x; unlink: y; subclass: z'];
        yield 'keyword without colon' => ['link -> icon'];
        yield 'markdown' => ["a: |md\n  # Title\n  **bold** [site](https://example.com)\n|"];
        yield 'sql table' => ['t: {shape: sql_table; id: int; name: varchar}'];
        yield 'sql table with hyphenated names' => ['t: {shape: sql-table; id: int; org: int; primary-key: [id; org]}'];
        yield 'words containing src' => ['srcset -> dst; my-src: x; src -> dst'];
        yield 'quoted src key' => ['"src": Source code'];
        yield 'annotation' => ['a: {annotation: "**Note** [docs](https://example.com)"}'];
    }

    #[DataProvider('safeSourceProvider')]
    public function testSafeSourcesAreAccepted(string $source): void
    {
        UntrustedSource::check($source);

        $this->addToAssertionCount(1);
    }

    public function testErrorGivesTheLineOfTheFeature(): void
    {
        try {
            UntrustedSource::check("a -> b\nb -> c\n\nc.link: https://example.com\n");
            self::fail('An UnsafeSourceException should have been thrown.');
        } catch (UnsafeSourceException $e) {
            self::assertSame(4, $e->getD2Line());
            self::assertSame('Unsafe D2 source at line 4: the "link" keyword is not allowed in untrusted sources, d2 keeps the URL scheme of links, so a "javascript:" link would run in the page', $e->getMessage());
        }
    }

    public function testFirstFeatureIsReported(): void
    {
        try {
            UntrustedSource::check("a\nb: @secret\nc.icon: x\n");
            self::fail('An UnsafeSourceException should have been thrown.');
        } catch (UnsafeSourceException $e) {
            self::assertSame(2, $e->getD2Line());
            self::assertStringStartsWith('Unsafe D2 source at line 2: imports ("@file") are not allowed', $e->getMessage());
        }
    }

    public function testLinesJoinedByEscapedLineBreaksAreCounted(): void
    {
        try {
            UntrustedSource::check("a: one \\\ntwo\nb: \\\"x\\\"\r\nc.ic\\\r\non: x\n");
            self::fail('An UnsafeSourceException should have been thrown.');
        } catch (UnsafeSourceException $e) {
            self::assertSame(4, $e->getD2Line());
        }
    }

    public function testInvalidUtf8IsChecked(): void
    {
        $this->expectException(UnsafeSourceException::class);

        UntrustedSource::check("a: \xff\xfe\na.icon: x");
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unsafeSvgProvider(): iterable
    {
        yield 'script' => ['<svg><g class="x"><script>alert(1)</script></g></svg>', 'a <script> element'];
        yield 'script with spaces' => ['<svg>< SCRIPT >alert(1)</script></svg>', 'a <SCRIPT> element'];
        yield 'iframe' => ['<svg><iframe src="https://example.com"></iframe></svg>', 'a <iframe> element'];
        yield 'foreignObject' => ['<svg><foreignObject><div>x</div></foreignObject></svg>', 'a <foreignObject> element'];
        yield 'animated href' => ['<svg><a><set attributeName="href" to="javascript:alert(1)"/></a></svg>', 'a <set> element'];
        yield 'event handler' => ['<svg><g class="x" onmouseover="alert(1)"></g></svg>', 'an "onmouseover" attribute'];
        yield 'javascript link' => ['<svg><a href="javascript:alert(1)" xlink:href="javascript:alert(1)"><rect/></a></svg>', 'a "javascript:" URL'];
        yield 'link with entities' => ['<svg><a href="java&#x09;script&#58;alert(1)"><rect/></a></svg>', 'a "javascript:" URL'];
        yield 'link with spaces' => ['<svg><a xlink:href=" JaVaScRiPt:alert(1)"><rect/></a></svg>', 'a "javascript:" URL'];
        yield 'single-quoted link' => ["<svg><a href='vbscript:x'><rect/></a></svg>", 'a "vbscript:" URL'];
        yield 'unquoted link' => ['<svg><a href=javascript:alert(1)><rect/></a></svg>', 'a "javascript:" URL'];
        yield 'data link' => ['<svg><a href="data:text/html,&lt;script&gt;alert(1)&lt;/script&gt;"><rect/></a></svg>', 'a "data:" URL'];
        yield 'data image' => ['<svg><image href="data:text/plain;base64,c2VjcmV0"/></svg>', 'a "data:" URL'];
        yield 'file image' => ['<svg><image href="file:///etc/passwd"/></svg>', 'a "file:" URL'];
    }

    #[DataProvider('unsafeSvgProvider')]
    public function testUnsafeSvgIsRejected(string $svg, string $content): void
    {
        $this->expectException(UnsafeSourceException::class);
        $this->expectExceptionMessage(\sprintf('The SVG rendered from an untrusted D2 source contains %s, so it is not output', $content));

        UntrustedSource::checkSvg($svg);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function safeSvgProvider(): iterable
    {
        yield 'shapes and text' => ['<svg><style>.a{fill:red}</style><g class="YQ=="><rect x="0"/><text>a -&gt; b</text></g></svg>'];
        yield 'escaped markup in text' => ['<svg><text>&lt;script&gt;alert(1)&lt;/script&gt; onclick="x" href="javascript:x"</text><title>&lt;img onerror=x&gt;</title></svg>'];
        yield 'http, https and mailto links' => ['<svg><a href="https://example.com" xlink:href="http://example.com"/><a href="mailto:a@example.com"/></svg>'];
        yield 'relative and fragment links' => ['<svg><a href="#board"/><a href="/docs"/><a href="docs/page:1"/><use href="#mask"/></svg>'];
    }

    #[DataProvider('safeSvgProvider')]
    public function testSafeSvgIsAccepted(string $svg): void
    {
        UntrustedSource::checkSvg($svg);

        $this->addToAssertionCount(1);
    }

    /**
     * Each case makes a different regular expression fail, at a limit the earlier ones still pass.
     * JIT-compiled expressions never fail at the tag and URL searches, and PHP keeps compiled
     * expressions for the whole process: hence the separate process, compiling them without JIT.
     *
     * @return iterable<string, array{string, string, 'check'|'checkSvg', string}>
     */
    public static function uncheckableProvider(): iterable
    {
        yield 'source' => ['pcre.backtrack_limit', '1', 'check', str_repeat("icon     x\n", 50)];
        yield 'SVG elements' => ['pcre.backtrack_limit', '1', 'checkSvg', '<svg><rect x="0" y="0"/></svg>'];
        // The element and handler checks pass, the tag search fails.
        yield 'SVG tags' => ['pcre.backtrack_limit', '1', 'checkSvg', '<a>'];
        // The URL attribute check nests more backtracking points than the checks before it.
        yield 'SVG URLs' => ['pcre.recursion_limit', '4', 'checkSvg', '<a href="x">'];
    }

    /**
     * @param 'check'|'checkSvg' $method
     */
    #[DataProvider('uncheckableProvider')]
    #[RunInSeparateProcess]
    public function testRegularExpressionErrorsRejectTheDiagram(string $setting, string $limit, string $method, string $diagram): void
    {
        $previous = \ini_get($setting);
        $jit = \ini_get('pcre.jit');
        ini_set($setting, $limit);
        ini_set('pcre.jit', '0');

        try {
            match ($method) {
                'check' => UntrustedSource::check($diagram),
                'checkSvg' => UntrustedSource::checkSvg($diagram),
            };
            self::fail('The diagram should have been rejected.');
        } catch (UnsafeSourceException $e) {
            self::assertStringStartsWith('The untrusted D2 diagram could not be checked: ', $e->getMessage());
        } finally {
            ini_set($setting, (string) $previous);
            ini_set('pcre.jit', (string) $jit);
        }
    }
}
