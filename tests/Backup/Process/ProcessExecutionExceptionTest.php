<?php

declare(strict_types=1);

namespace App\Tests\Backup\Process;

use App\Backup\Process\ProcessExecutionException;
use App\Backup\Process\ProcessOutcome;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ProcessExecutionExceptionTest extends TestCase
{
    public function testSummaryLeavesOutTheStderrTheMessageCarries(): void
    {
        $exception = new ProcessExecutionException(new ProcessOutcome(false, '', 'disk full', 2, 'restic backup'));

        $this->assertSame('Process failed (exit 2): restic backup', $exception->summary);
        $this->assertSame('Process failed (exit 2): restic backup | stderr: disk full', $exception->getMessage());
    }

    public function testExplicitMessageIsBothTheSummaryAndTheMessage(): void
    {
        $exception = new ProcessExecutionException(new ProcessOutcome(false, '', 'ignored', -1, 'rclone sync'), 'Process launch/runtime failure: timeout');

        $this->assertSame('Process launch/runtime failure: timeout', $exception->summary);
        $this->assertSame('Process launch/runtime failure: timeout', $exception->getMessage());
    }

    public function testSummaryOfGivesTheSummaryOfAProcessFailureAndTheMessageOfAnyOtherError(): void
    {
        $this->assertSame('Process failed (exit 2): restic backup', ProcessExecutionException::summaryOf(new ProcessExecutionException(new ProcessOutcome(false, '', 'disk full', 2, 'restic backup'))));
        $this->assertSame('boom', ProcessExecutionException::summaryOf(new RuntimeException('boom')));
    }
}
