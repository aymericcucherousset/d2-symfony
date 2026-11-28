<?php

declare(strict_types=1);

namespace Aymericcucherousset\D2Symfony\Core\Exception;

/**
 * Thrown when an untrusted D2 source uses a feature that is not allowed for untrusted sources
 * (imports, icons, links…), or when the SVG rendered from it contains active content.
 *
 * @see \Aymericcucherousset\D2Symfony\Core\RenderOptions::$untrusted
 */
final class UnsafeSourceException extends \InvalidArgumentException implements D2Exception
{
    /**
     * @param int|null $d2Line line of the D2 source using the feature, null when the rendered SVG was rejected
     */
    public function __construct(string $message, private readonly ?int $d2Line = null, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Returns the line of the D2 source using the rejected feature (1-based), or null when the rendered SVG was rejected.
     */
    public function getD2Line(): ?int
    {
        return $this->d2Line;
    }
}
