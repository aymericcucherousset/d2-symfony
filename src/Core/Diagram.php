<?php

declare(strict_types=1);

namespace Aymericcucherousset\D2Symfony\Core;

use Aymericcucherousset\D2Symfony\Core\Exception\InvalidArgumentException;
use Aymericcucherousset\D2Symfony\Core\Exception\UnsafeSourceException;

/**
 * Immutable D2 diagram to render: its source and render options.
 *
 * With the untrusted option ({@see RenderOptions::$untrusted}), the source is checked when
 * the diagram is created: no renderer, cache or fallback can render an unsafe one.
 */
final readonly class Diagram
{
    /**
     * @throws InvalidArgumentException when the source is empty
     * @throws UnsafeSourceException    when the options mark the source as untrusted and it uses an unsafe feature
     */
    public function __construct(
        public string $source,
        public RenderOptions $options = new RenderOptions(),
    ) {
        if ('' === trim($source)) {
            throw new InvalidArgumentException('The D2 source must not be empty.');
        }

        if ($options->untrusted) {
            UntrustedSource::check($source);
        }
    }

    public function withSource(string $source): self
    {
        return new self($source, $this->options);
    }

    public function withOptions(RenderOptions $options): self
    {
        return new self($this->source, $options);
    }

    /**
     * Returns a stable hash of the source and options, suitable as part of a cache key.
     */
    public function fingerprint(): string
    {
        return hash('sha256', $this->source."\0".$this->options->fingerprint());
    }
}
