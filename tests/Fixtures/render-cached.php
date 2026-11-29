<?php

declare(strict_types=1);

/*
 * Renders "a -> b" with a BinaryRenderer cached in a filesystem pool, and prints the SVG.
 *
 * Usage: php render-cached.php <cache directory> <d2 binary>
 */

use Aymericcucherousset\D2Symfony\Core\BinaryRenderer;
use Aymericcucherousset\D2Symfony\Core\CachedRenderer;
use Aymericcucherousset\D2Symfony\Core\Diagram;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\LockRegistry;

require dirname(__DIR__, 2).'/vendor/autoload.php';

[, $cacheDir, $binary] = $argv + [null, '', ''];

$pool = new FilesystemAdapter('d2', 0, $cacheDir);
// Symfony Cache only locks outside the CLI, like in PHP-FPM: lock here too, as for a web request.
$pool->setCallbackWrapper(LockRegistry::compute(...));

$renderer = new CachedRenderer(new BinaryRenderer($binary), $pool);

echo $renderer->render(new Diagram('a -> b'));
