<?php

declare(strict_types=1);

namespace App\Tests\Backup\Process;

use App\Backup\Process\ProcessExecutionException;
use App\Backup\Process\ProcessRunner;
use PHPUnit\Framework\TestCase;

final class ProcessRunnerTest extends TestCase
{
    public function testSuccessfulCommandReturnsSuccessOutcome(): void
    {
        $outcome = new ProcessRunner()->runShell('echo "${MSG}"', ['MSG' => 'hi'], 5);

        self::assertTrue($outcome->successful);
        self::assertSame(0, $outcome->exitCode);
        self::assertStringContainsString('hi', $outcome->output);
    }

    public function testFailingCommandReturnsFailureOutcome(): void
    {
        $outcome = new ProcessRunner()->runShell('exit 7', [], 5);

        self::assertFalse($outcome->successful);
        self::assertSame(7, $outcome->exitCode);
    }
    public function testTimeoutRaisesExecutionExceptionCarryingTheOutcome(): void
    {
        try {
            new ProcessRunner()->runShell('echo started; sleep 5', [], 1);
            $this->fail('ProcessExecutionException was not thrown');
        } catch (ProcessExecutionException $exception) {
            $this->assertStringStartsWith('Process launch/runtime failure: The process "echo started; sleep 5" exceeded the timeout of 1 seconds.', $exception->getMessage());
            $this->assertFalse($exception->outcome->successful);
            $this->assertSame("started\n", $exception->outcome->output);
            $this->assertStringContainsString('exceeded the timeout', $exception->outcome->errorOutput);
            $this->assertSame('echo started; sleep 5', $exception->outcome->command);
        }
    }

    public function testWithoutTimeoutKeepsSymfonyDefault(): void
    {
        $outcome = new ProcessRunner()->runShell('printf err >&2');

        self::assertTrue($outcome->successful);
        self::assertSame('err', $outcome->errorOutput);
    }
}
