<?php

declare(strict_types=1);

/*
 * Fails when the line coverage of a Clover report is under a floor.
 * Usage: php bin/coverage-floor.php <clover.xml> <minimum percent>
 */

/** @var list<string> $arguments */
$arguments = $_SERVER['argv'] ?? [];
[, $report, $minimum] = $arguments + [null, 'coverage.clover.xml', '70'];

$xml = @simplexml_load_file((string) $report);
if (false === $xml || !isset($xml->project->metrics)) {
    fwrite(\STDERR, sprintf("Cannot read the Clover report %s\n", $report));
    exit(2);
}

$statements = (int) $xml->project->metrics['statements'];
$covered = (int) $xml->project->metrics['coveredstatements'];
$percent = 0 === $statements ? 0.0 : 100 * $covered / $statements;

printf("Line coverage: %.2f%% (%d/%d), floor: %s%%\n", $percent, $covered, $statements, $minimum);

if ($percent < (float) $minimum) {
    fwrite(\STDERR, "Line coverage is under the floor.\n");
    exit(1);
}
