<?php

declare(strict_types=1);

/*
 * Renders the README diagram (docs/example.d2) to docs/images/example.svg with the bundle's own
 * d2:render command, as one animated SVG showing each step for 1.5 seconds.
 *
 * Usage: composer readme-diagram [-- <path to the d2 binary>]
 * Needs d2 v0.10.0 or later, which writes animated diagrams to stdout.
 */

use Aymericcucherousset\D2Symfony\Command\RenderCommand;
use Aymericcucherousset\D2Symfony\Core\BinaryRenderer;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutput;

require \dirname(__DIR__, 2).'/vendor/autoload.php';

$root = \dirname(__DIR__, 2);
$binary = $argv[1] ?? 'd2';

exit((new RenderCommand(new BinaryRenderer($binary)))->run(new ArrayInput([
    'input' => $root.'/docs/example.d2',
    '--output' => $root.'/docs/images/example.svg',
    '--animate-interval' => '1500',
]), new ConsoleOutput()));
