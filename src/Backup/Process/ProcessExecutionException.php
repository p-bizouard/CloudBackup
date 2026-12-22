<?php

namespace App\Backup\Process;

use RuntimeException;

final class ProcessExecutionException extends RuntimeException
{
    /** The failure without its stderr, which the caller has already logged. */
    public readonly string $summary;

    public function __construct(public readonly ProcessOutcome $outcome, ?string $message = null)
    {
        $this->summary = $message ?? \sprintf('Process failed (exit %d): %s', $outcome->exitCode, $outcome->command);

        parent::__construct($message ?? \sprintf('%s | stderr: %s', $this->summary, $outcome->errorOutput));
    }
}
