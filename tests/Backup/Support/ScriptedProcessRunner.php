<?php

declare(strict_types=1);

namespace App\Tests\Backup\Support;

use App\Backup\Process\ProcessOutcome;
use App\Backup\Process\ProcessRunnerInterface;
use LogicException;

final class ScriptedProcessRunner implements ProcessRunnerInterface
{
    /** @var list<array{string, bool, string, string}> */
    private array $script = [];

    /** @var list<array{command: string, env: array<string, scalar|null>, timeout: ?int, files: array<string, string>}> */
    public array $calls = [];

    /**
     * Commands are matched on their first word sequence: the first rule whose prefix starts the
     * command wins. Files named by $captureFiles env keys are read while the command "runs".
     *
     * @param list<string> $captureFiles
     */
    public function __construct(private readonly array $captureFiles = [])
    {
    }

    public function on(string $commandPrefix, bool $successful = true, string $output = '', string $errorOutput = ''): self
    {
        $this->script[] = [$commandPrefix, $successful, $output, $errorOutput];

        return $this;
    }

    public function runShell(string $command, array $env = [], ?int $timeoutSeconds = null): ProcessOutcome
    {
        $files = [];
        foreach ($this->captureFiles as $key) {
            if (isset($env[$key]) && is_file((string) $env[$key])) {
                $files[$key] = (string) file_get_contents((string) $env[$key]);
            }
        }
        $this->calls[] = ['command' => $command, 'env' => $env, 'timeout' => $timeoutSeconds, 'files' => $files];

        foreach ($this->script as [$prefix, $successful, $output, $errorOutput]) {
            if (str_starts_with(ltrim($command), $prefix)) {
                return new ProcessOutcome($successful, $output, $errorOutput, $successful ? 0 : 1, $command);
            }
        }

        throw new LogicException(\sprintf('Unexpected command: %s', $command));
    }

    /**
     * @return list<string>
     */
    public function commands(): array
    {
        return array_column($this->calls, 'command');
    }
}
