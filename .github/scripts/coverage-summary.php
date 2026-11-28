<?php

declare(strict_types=1);

/*
 * Prints a Markdown summary of a PHPUnit Clover coverage report (total, then
 * the files that are not fully covered), and fails under a minimum line coverage.
 *
 * Usage: php coverage-summary.php <clover.xml> [minimum line coverage, in %]
 */

$usage = 'Usage: php coverage-summary.php <clover.xml> [minimum, in %]';
$path = $argv[1] ?? null;
if (null === $path || !is_file($path)) {
    fwrite(\STDERR, $usage.\PHP_EOL);
    exit(2);
}
$minimum = isset($argv[2]) ? (float) $argv[2] : 0.0;

$xml = simplexml_load_file($path);
if (false === $xml || !isset($xml->project->metrics)) {
    fwrite(\STDERR, "$path is not a Clover coverage report.".\PHP_EOL);
    exit(2);
}

$percent = static fn (int $covered, int $total): float => 0 === $total ? 100.0 : 100 * $covered / $total;
$format = static fn (float $percent): string => number_format(floor($percent * 100) / 100, 2).' %';

$metrics = $xml->project->metrics;
$lines = [(int) $metrics['coveredstatements'], (int) $metrics['statements']];
$methods = [(int) $metrics['coveredmethods'], (int) $metrics['methods']];
$total = $percent(...$lines);

$files = [];
foreach ($xml->xpath('//file') ?: [] as $file) {
    $covered = (int) $file->metrics['coveredstatements'];
    $statements = (int) $file->metrics['statements'];
    if ($covered < $statements) {
        $name = (string) $file['name'];
        $relative = preg_replace('#^.*?/(src/)#', '$1', $name) ?? $name;
        $files[$relative] = [$covered, $statements];
    }
}
uasort($files, static fn (array $a, array $b): int => $percent(...$a) <=> $percent(...$b));

$out = ['## Code coverage', ''];
$out[] = '| | Covered | Total | Coverage |';
$out[] = '| --- | ---: | ---: | ---: |';
$out[] = sprintf('| Lines | %d | %d | **%s** |', $lines[0], $lines[1], $format($total));
$out[] = sprintf('| Methods | %d | %d | %s |', $methods[0], $methods[1], $format($percent(...$methods)));
$out[] = '';

if ([] === $files) {
    $out[] = 'Every line of `src/` is covered.';
} else {
    $out[] = '<details><summary>Files not fully covered ('.count($files).')</summary>';
    $out[] = '';
    $out[] = '| File | Uncovered lines | Coverage |';
    $out[] = '| --- | ---: | ---: |';
    foreach ($files as $name => [$covered, $statements]) {
        $out[] = sprintf('| `%s` | %d | %s |', $name, $statements - $covered, $format($percent($covered, $statements)));
    }
    $out[] = '';
    $out[] = '</details>';
}

if ($minimum > 0) {
    $out[] = '';
    $out[] = $total >= $minimum
        ? sprintf('Line coverage is above the %s minimum.', $format($minimum))
        : sprintf('**Line coverage is under the %s minimum.**', $format($minimum));
}

echo implode(\PHP_EOL, $out).\PHP_EOL;

if ($total < $minimum) {
    fwrite(\STDERR, sprintf('Line coverage %s is under the %s minimum.', $format($total), $format($minimum)).\PHP_EOL);
    exit(1);
}
