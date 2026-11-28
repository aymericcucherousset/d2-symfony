<?php

declare(strict_types=1);

namespace Aymericcucherousset\D2Symfony\Twig;

use Aymericcucherousset\D2Symfony\Core\Diagram;
use Aymericcucherousset\D2Symfony\Core\Exception\D2Exception;
use Aymericcucherousset\D2Symfony\Core\Exception\InvalidArgumentException;
use Aymericcucherousset\D2Symfony\Core\Exception\RenderException;
use Aymericcucherousset\D2Symfony\Core\Exception\UnsafeSourceException;
use Aymericcucherousset\D2Symfony\Core\Format;
use Aymericcucherousset\D2Symfony\Core\Renderer;
use Aymericcucherousset\D2Symfony\Core\RenderOptions;
use Aymericcucherousset\D2Symfony\Core\UntrustedSource;
use Twig\Error\RuntimeError;
use Twig\Extension\RuntimeExtensionInterface;

/**
 * @internal
 */
final readonly class D2Runtime implements RuntimeExtensionInterface
{
    public function __construct(
        private Renderer $renderer,
        private RenderOptions $defaults = new RenderOptions(),
        private ?D2FileLoader $files = null,
    ) {
    }

    /**
     * Renders D2 source to inline SVG markup.
     *
     * @param array<array-key, mixed> $options overrides of the default options, see {@see RenderOptions}
     *
     * @throws D2Exception
     * @throws InvalidArgumentException when the options ask for another format than SVG
     * @throws UnsafeSourceException    when the source is untrusted and uses an unsafe feature, or its SVG has active content
     */
    public function render(string|\Stringable $source, array $options = []): string
    {
        $options = $this->defaults->merge($options);
        if (Format::Svg !== $options->format) {
            throw new InvalidArgumentException(\sprintf('The "d2" filter and tag output inline SVG and cannot render to %s; use the "d2_data_uri" filter instead.', strtoupper($options->format->value)));
        }

        $svg = $this->renderer->render(new Diagram((string) $source, $options));
        if ($options->untrusted) {
            UntrustedSource::checkSvg($svg);
        }

        // An XML declaration is not valid inside an HTML document.
        return preg_replace('/^\s*<\?xml[^>]*\?>\s*/', '', $svg) ?? $svg;
    }

    /**
     * Renders a `.d2` file, relative to the configured root directory, to inline SVG markup.
     *
     * The file is read on each call; rendered SVG is cached by content, so editing the file
     * renders it again.
     *
     * @param array<array-key, mixed> $options overrides of the default options, see {@see RenderOptions}
     *
     * @throws D2Exception
     * @throws RuntimeError when D2 rejects the file, or the file is untrusted and unsafe
     */
    public function renderFile(string|\Stringable $path, array $options = []): string
    {
        if (null === $this->files) {
            throw new InvalidArgumentException('The d2_file() function requires a root directory: pass a D2FileLoader to the D2Runtime.');
        }

        $path = (string) $path;

        try {
            return $this->render($this->files->load($path), $options);
        } catch (RenderException|UnsafeSourceException $e) {
            // Tell which file the D2 line refers to; Twig adds the template and line of the call.
            throw new RuntimeError(\sprintf('%s (in D2 file "%s")', $e->getMessage(), $path), -1, null, $e);
        }
    }

    /**
     * Renders D2 source to a base64 data URI, PNG by default (e.g. for PDF generators and emails).
     *
     * @param array<array-key, mixed> $options overrides of the default options, see {@see RenderOptions};
     *                                         "format" selects SVG, PNG (default, also when null) or PDF
     *
     * @throws D2Exception
     */
    public function dataUri(string|\Stringable $source, array $options = []): string
    {
        // A null format means "the default" here too, which is PNG for data URIs.
        $options = $this->defaults->merge([...$options, 'format' => $options['format'] ?? Format::Png]);

        return 'data:'.$options->format->mimeType().';base64,'.base64_encode($this->renderer->render(new Diagram((string) $source, $options)));
    }

    /**
     * Renders the body of a `{% d2 %}` tag; D2 errors point to the matching template line.
     *
     * @internal called by the code compiled from {@see Node\D2Node}
     *
     * @param array<array-key, mixed> $options
     * @param int                     $bodyLine template line of the first line of the D2 source
     *
     * @throws D2Exception
     * @throws RuntimeError when D2 reports an error, or the untrusted source uses an unsafe feature, at a known line
     */
    public function renderTag(string|\Stringable $source, array $options, int $bodyLine): string
    {
        try {
            return $this->render($source, $options);
        } catch (RenderException|UnsafeSourceException $e) {
            $d2Line = $e->getD2Line();
            if (null === $d2Line) {
                throw $e;
            }

            // Exact for static bodies; Twig expressions printing several lines shift the following ones.
            throw new RuntimeError($e->getMessage(), $bodyLine + $d2Line - 1, null, $e);
        }
    }
}
