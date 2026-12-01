<?php

declare(strict_types=1);

namespace Aymericcucherousset\D2Symfony\Core;

use Aymericcucherousset\D2Symfony\Core\Exception\UnsafeSourceException;

/**
 * Checks D2 sources written by untrusted users, and the SVG rendered from them.
 *
 * d2 is a compiler meant for trusted input: imports and icons read files (and URLs)
 * from the server, links keep any URL scheme, and some keywords are written in the
 * SVG without escaping. {@see check()} rejects these features before d2 runs;
 * {@see checkSvg()} rejects active content in the output, should d2 let some through.
 *
 * The source check does not parse D2: it matches the features anywhere in the source,
 * strings and comments included, after resolving backslash escapes like d2 does.
 * It may reject a harmless source (a label containing "link:"), never the reverse.
 *
 * @see RenderOptions::$untrusted
 *
 * @internal
 */
final class UntrustedSource
{
    /** Keyword => why it is rejected. */
    private const KEYWORDS = [
        'icon' => 'd2 reads the file or downloads the URL of icons and images on the server',
        'src' => 'd2 reads the file or downloads the URL of image shapes ("shape.src") on the server',
        'link' => 'd2 keeps the URL scheme of links, so a "javascript:" link would run in the page',
        'class' => 'd2 writes class names in the SVG without escaping them',
        'constraint' => 'd2 writes SQL table constraints in the SVG without escaping them',
    ];

    /**
     * Imports: an "@" that does not follow a character of a word or a quote, e.g. "x: @file",
     * "...@file", "x:@'file'", but not "user@example.com" or "x: '@user'".
     *
     * Keywords: followed by a colon, and not preceded by a character of a word, in any case (d2
     * v0.10.0 and later ignore the case of unquoted keywords). "src" is the image of a shape since d2
     * v0.10.1 ("shape.src: /path", or "shape: {src: /path}"): a shape named "src" must be quoted.
     * Non-ASCII characters may be whitespace for d2, so they never make a match fail.
     */
    private const PATTERN = '/(?<import>(?<![A-Za-z0-9_+\-"\'])@)|(?<![A-Za-z0-9_\-])(?<keyword>icon|src|link|class|constraint)[\s\x80-\xff]*:/i';

    /** Elements running scripts or loading documents. */
    private const ELEMENTS_PATTERN = '/<\s*(script|iframe|object|embed|foreignObject)\b|<\s*(set|animate)\b[^>]*\battributeName\s*=\s*["\']?\s*(?:xlink:)?href/i';

    /** Event handler attributes (onclick, onload…), inside a tag. */
    private const HANDLER_PATTERN = '/<[^>]*\s(on[a-z]+)\s*=/i';

    /** URL attributes, inside a tag. */
    private const URL_PATTERN = '/\s(?:xlink:)?(?:href|src)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i';

    private const ALLOWED_SCHEMES = ['http', 'https', 'mailto'];

    /**
     * @throws UnsafeSourceException when the source uses imports, icons, image sources, links, classes or SQL constraints
     */
    public static function check(string $source): void
    {
        [$unescaped, $joinedLines] = self::unescape($source);

        $found = preg_match(self::PATTERN, $unescaped, $match, \PREG_OFFSET_CAPTURE | \PREG_UNMATCHED_AS_NULL);
        if (0 === $found) {
            return;
        }
        if (false === $found) {
            throw self::uncheckable();
        }

        $offset = (int) $match[0][1];
        $line = 1 + substr_count($unescaped, "\n", 0, $offset) + \count(array_filter($joinedLines, static fn (int $joined): bool => $joined <= $offset));

        if (null !== $match['import'][0]) {
            throw new UnsafeSourceException(\sprintf('Unsafe D2 source at line %d: imports ("@file") are not allowed in untrusted sources, d2 reads the imported files on the server', $line), $line);
        }

        $keyword = strtolower((string) $match['keyword'][0]);

        throw new UnsafeSourceException(\sprintf('Unsafe D2 source at line %d: the "%s" keyword is not allowed in untrusted sources, %s', $line, $keyword, self::KEYWORDS[$keyword]), $line);
    }

    /**
     * @throws UnsafeSourceException when the SVG contains scripts, event handlers or URLs with a scheme other than http(s) and mailto
     */
    public static function checkSvg(string $svg): void
    {
        if (self::matches(self::ELEMENTS_PATTERN, $svg, $match)) {
            self::rejectSvg(\sprintf('a <%s> element', '' !== $match[1] ? $match[1] : $match[2]));
        }

        if (self::matches(self::HANDLER_PATTERN, $svg, $match)) {
            self::rejectSvg(\sprintf('an "%s" attribute', $match[1]));
        }

        if (false === preg_match_all('/<[^>]+>/', $svg, $tags)) {
            throw self::uncheckable();
        }
        foreach ($tags[0] as $tag) {
            if (false === preg_match_all(self::URL_PATTERN, $tag, $urls, \PREG_SET_ORDER | \PREG_UNMATCHED_AS_NULL)) {
                throw self::uncheckable();
            }
            foreach ($urls as $url) {
                $scheme = self::scheme($url[1] ?? $url[2] ?? $url[3] ?? '');
                if (null !== $scheme && !\in_array($scheme, self::ALLOWED_SCHEMES, true)) {
                    self::rejectSvg(\sprintf('a "%s:" URL', $scheme));
                }
            }
        }
    }

    /**
     * Resolves backslash escapes like d2 does in unquoted strings ("i\con" is "icon"), so that
     * they cannot hide a feature. Escaped line breaks are removed: their offsets in the returned
     * string are returned too, to compute line numbers of the original source.
     *
     * @return array{string, list<int>}
     */
    private static function unescape(string $source): array
    {
        $joinedLines = [];
        $removed = 0;

        $unescaped = preg_replace_callback('/\\\\(\r\n|.)/s', static function (array $match) use (&$joinedLines, &$removed): string {
            [$escape, $offset] = $match[0];
            $char = $match[1][0];
            $isLineBreak = "\n" === $char || "\r\n" === $char;

            if ($isLineBreak) {
                $joinedLines[] = $offset - $removed;
            }
            $removed += \strlen($escape) - ($isLineBreak ? 0 : \strlen($char));

            return $isLineBreak ? '' : $char;
        }, $source, flags: \PREG_OFFSET_CAPTURE);

        return [$unescaped ?? throw self::uncheckable(), $joinedLines];
    }

    /**
     * Returns the lowercase scheme of a URL attribute value as a browser reads it, or null for a relative URL.
     */
    private static function scheme(string $value): ?string
    {
        // Browsers decode entities, and ignore control characters and spaces ("java&#9;script:").
        $url = preg_replace('/[\x00-\x20\x7f]+/', '', html_entity_decode($value, \ENT_QUOTES | \ENT_HTML5, 'UTF-8')) ?? '';

        return 1 === preg_match('/^([a-z][a-z0-9+.\-]*):/i', $url, $match) ? strtolower($match[1]) : null;
    }

    /**
     * @param array<array-key, string> $match
     *
     * @param-out array<array-key, string> $match
     */
    private static function matches(string $pattern, string $subject, ?array &$match): bool
    {
        return match (preg_match($pattern, $subject, $match)) {
            1 => true,
            0 => false,
            default => throw self::uncheckable(),
        };
    }

    /**
     * The checks fail closed: a regular expression error (e.g. the backtracking limit) rejects the diagram.
     */
    private static function uncheckable(): UnsafeSourceException
    {
        return new UnsafeSourceException(\sprintf('The untrusted D2 diagram could not be checked: %s.', preg_last_error_msg()));
    }

    private static function rejectSvg(string $content): never
    {
        throw new UnsafeSourceException(\sprintf('The SVG rendered from an untrusted D2 source contains %s, so it is not output', $content));
    }
}
