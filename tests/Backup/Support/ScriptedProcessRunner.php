<?php

declare(strict_types=1);

namespace App\Tests\Backup\Support;

use App\Backup\Process\ProcessOutcome;
use App\Backup\Process\ProcessRunnerInterface;
use LogicException;

final class ScriptedProcessRunner implements ProcessRunnerInterface
{
    /** @var array<int, array{string, bool, string, string, bool, bool}> */
    private array $script = [];

    /** @var list<array{command: string, env: array<string, scalar|null>, timeout: ?int, files: array<string, string>}> */
    public array $calls = [];

    /**
     * The first matching rule wins: on() matches a command prefix, onContaining() any substring,
     * and a rule added with $once is dropped after its first match.
     * Files named by $captureFiles env keys, and /tmp/<prefix>_<id> files named in the command,
     * are read while the command "runs".
     *
     * @param list<string> $captureFiles
     */
    public function __construct(private readonly array $captureFiles = [])
    {
    }

    public function on(string $commandPrefix, bool $successful = true, string $output = '', string $errorOutput = '', bool $once = false): self
    {
        $this->script[] = [$commandPrefix, $successful, $output, $errorOutput, false, $once];

        return $this;
    }

    public function onContaining(string $needle, bool $successful = true, string $output = '', string $errorOutput = '', bool $once = false): self
    {
        $this->script[] = [$needle, $successful, $output, $errorOutput, true, $once];

        return $this;
    }

    public function runShell(string $command, array $env = [], ?int $timeoutSeconds = null): ProcessOutcome
    {
        $this->calls[] = ['command' => $command, 'env' => $env, 'timeout' => $timeoutSeconds, 'files' => $this->capturedFiles($command, $env)];

        foreach ($this->script as $index => [$pattern, $successful, $output, $errorOutput, $anywhere, $once]) {
            if ($anywhere ? str_contains($command, $pattern) : str_starts_with(ltrim($command), $pattern)) {
                if ($once) {
                    unset($this->script[$index]);
                }

                return new ProcessOutcome($successful, $output, $errorOutput, $successful ? 0 : 1, $command);
            }
        }

        throw new LogicException(\sprintf('Unexpected command: %s', $command));
    }

    /**
     * Reads the temporary files a command uses before the source deletes them.
     *
     * @param array<string, scalar|null> $env
     *
     * @return array<string, string>
     */
    private function capturedFiles(string $command, array $env): array
    {
        $files = [];
        foreach ($this->captureFiles as $key) {
            if (isset($env[$key]) && is_file((string) $env[$key])) {
                $files[$key] = (string) file_get_contents((string) $env[$key]);
            }
        }
        preg_match_all('#/tmp/[A-Za-z]+_[A-Za-z0-9]+#', $command, $paths);
        foreach ($paths[0] as $path) {
            if (is_file($path)) {
                $files[$path] = (string) file_get_contents($path);
            }
        }

        return $files;
    }

    /**
     * @return list<string>
     */
    public function commands(): array
    {
        return array_column($this->calls, 'command');
    }
}
