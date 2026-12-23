<?php

namespace App\Backup\Process;

use RuntimeException;
use Throwable;

final class ProcessExecutionException extends RuntimeException
{
    public readonly string $summary;

    public function __construct(public readonly ProcessOutcome $outcome, ?string $message = null)
    {
        $this->summary = $message ?? \sprintf('Process failed (exit %d): %s', $outcome->exitCode, $outcome->command);

        parent::__construct($message ?? \sprintf('%s | stderr: %s', $this->summary, $outcome->errorOutput));
    }

    public static function summaryOf(Throwable $throwable): string
    {
        return $throwable instanceof self ? $throwable->summary : $throwable->getMessage();
    }
}
