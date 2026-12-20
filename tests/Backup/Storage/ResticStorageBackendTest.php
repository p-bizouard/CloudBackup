<?php

declare(strict_types=1);

namespace App\Tests\Backup\Storage;

use DateTime;
use App\Backup\Logging\BackupLogger;
use App\Backup\Process\ProcessExecutionException;
use App\Backup\Process\ProcessOutcome;
use App\Backup\Process\ProcessRunnerInterface;
use App\Backup\Storage\ResticStorageBackend;
use App\Entity\Backup;
use App\Entity\BackupConfiguration;
use App\Entity\Storage;
use App\Tests\Backup\Support\RecordsBackupLogs;
use App\Tests\Backup\Support\ScriptedProcessRunner;
use DateTimeImmutable;
use Exception;
use PHPUnit\Framework\TestCase;

final class ResticStorageBackendTest extends TestCase
{
    use RecordsBackupLogs;

    public function testSupportsReturnsTrueOnlyForResticStorage(): void
    {
        $backend = new ResticStorageBackend(
            $this->createMock(ProcessRunnerInterface::class),
            $this->createMock(BackupLogger::class),
        );

        self::assertTrue($backend->supports(new Storage()->setType(Storage::TYPE_RESTIC)));
        self::assertFalse($backend->supports(new Storage()->setType(Storage::TYPE_RCLONE)));
        self::assertFalse($backend->supports(new Storage()->setType(Storage::TYPE_KOPIA)));
    }

    public function testInitRepositoryTreatsAlreadyInitialisedMarkerAsSuccess(): void
    {
        $runner = $this->createMock(ProcessRunnerInterface::class);
        $runner->method('runShell')->willReturn(new ProcessOutcome(
            successful: false,
            output: '',
            errorOutput: 'Fatal: create key in repository repository master key and config already initialized',
            exitCode: 1,
            command: 'restic init',
        ));

        $backend = new ResticStorageBackend($runner, $this->createMock(BackupLogger::class));

        $backend->initRepository($this->buildBackup());

        // No exception means the existing-repo marker was accepted.
        $this->addToAssertionCount(1);
    }

    public function testInitRepositoryRethrowsOnGenuineFailure(): void
    {
        $runner = $this->createMock(ProcessRunnerInterface::class);
        $runner->method('runShell')->willReturn(new ProcessOutcome(
            successful: false,
            output: '',
            errorOutput: 'permission denied',
            exitCode: 1,
            command: 'restic init',
        ));

        $backend = new ResticStorageBackend($runner, $this->createMock(BackupLogger::class));

        $this->expectException(ProcessExecutionException::class);
        $backend->initRepository($this->buildBackup());
    }

    public function testUploadLocalIssuesResticBackupWithTags(): void
    {
        $runner = $this->createMock(ProcessRunnerInterface::class);

        $runner->expects($this->once())
            ->method('runShell')
            ->willReturnCallback(function (string $command, array $env, ?int $timeout): ProcessOutcome {
                self::assertStringContainsString('--tag host="${RESTIC_TAG_VAL_0}"', $command);
                self::assertStringContainsString('--tag configuration="${RESTIC_TAG_VAL_1}"', $command);
                self::assertStringContainsString('--host cloudbackup', $command);
                self::assertSame('the-host', $env['RESTIC_TAG_VAL_0']);
                self::assertSame('the-config', $env['RESTIC_TAG_VAL_1']);
                self::assertSame('/tmp/payload', $env['DIRECTORY']);
                self::assertSame(ResticStorageBackend::UPLOAD_TIMEOUT, $timeout);

                return new ProcessOutcome(true, 'ok', '', 0, $command);
            });

        $backend = new ResticStorageBackend($runner, $this->createMock(BackupLogger::class));
        $backend->uploadLocal(
            $this->buildBackup(),
            '/tmp/payload',
            ['host' => 'the-host', 'configuration' => 'the-config'],
        );
    }

    public function testPruneRunsForgetWithKeepDailyAndKeepWeekly(): void
    {
        $runner = $this->createMock(ProcessRunnerInterface::class);

        $runner->expects($this->once())
            ->method('runShell')
            ->willReturnCallback(function (string $command): ProcessOutcome {
                self::assertStringContainsString('restic forget --prune', $command);
                self::assertStringContainsString('--keep-daily 7', $command);
                self::assertStringContainsString('--keep-weekly 4', $command);

                return new ProcessOutcome(true, '', '', 0, $command);
            });

        $backend = new ResticStorageBackend($runner, $this->createMock(BackupLogger::class));
        $backup = $this->buildBackup();
        $backup->getBackupConfiguration()->setKeepDaily(7);
        $backup->getBackupConfiguration()->setKeepWeekly(4);

        $backend->prune($backup);
    }

    private function scripted(ScriptedProcessRunner $runner): ResticStorageBackend
    {
        return new ResticStorageBackend($runner, $this->recordingBackupLogger());
    }

    private function snapshotsJson(string $modifier = '-1 hour'): string
    {
        return (string) json_encode([
            ['time' => '2020-01-01T00:00:00.000Z'],
            ['time' => new DateTimeImmutable($modifier)->format('Y-m-d\TH:i:s').'.5Z'],
        ]);
    }

    private function healthyRunner(int $latestSize = 150, ?string $snapshots = null): ScriptedProcessRunner
    {
        return new ScriptedProcessRunner()
            ->on('restic check', output: 'no errors were found')
            ->on('restic snapshots', output: $snapshots ?? $this->snapshotsJson())
            ->onContaining('--mode restore-size latest', output: \sprintf('{"total_size":%d}', $latestSize))
            ->onContaining('--mode raw-data latest', output: '{"total_size":90}')
            ->onContaining('--mode restore-size', output: '{"total_size":1000}')
            ->onContaining('--mode raw-data', output: '{"total_size":400}');
    }

    public function testInitRepositoryRunsSnapshotsOrInitWithRepositoryEnv(): void
    {
        $runner = new ScriptedProcessRunner()->on('(restic snapshots', output: 'created restic repository');
        $backup = $this->buildBackup();

        $this->scripted($runner)->initRepository($backup);

        $this->assertSame('p', $runner->calls[0]['env']['RESTIC_PASSWORD']);
        $this->assertSame('r/', $runner->calls[0]['env']['RESTIC_REPOSITORY']);
        $this->assertSame(ResticStorageBackend::INIT_TIMEOUT, $runner->calls[0]['timeout']);
    }

    public function testHealthCheckRecordsAllSizesWithCheckTags(): void
    {
        $runner = $this->healthyRunner();
        $backup = $this->buildBackup();
        $backup->getBackupConfiguration()->setResticCheckTags('host=web-01')->setMinimumBackupSize('100');

        $this->scripted($runner)->healthCheck($backup);

        $this->assertSame('restic snapshots --json --latest 1 -q --tag "${RESTIC_CHECK_TAG}"', $runner->calls[1]['command']);
        $this->assertSame('host=web-01', $runner->calls[1]['env']['RESTIC_CHECK_TAG']);
        $this->assertCount(6, $runner->calls);
        $this->assertSame(150, $backup->getResticSize());
        $this->assertSame(90, $backup->getResticDedupSize());
        $this->assertSame(1000, $backup->getResticTotalSize());
        $this->assertSame(400, $backup->getResticTotalDedupSize());
        $this->assertSame(150, $backup->getSize());
        $this->assertSame('100', $backup->getBackupConfiguration()->getMinimumBackupSize());
    }

    public function testHealthCheckRepairsOnceThenChecksAgain(): void
    {
        $runner = new ScriptedProcessRunner()
            ->on('restic check', successful: false, errorOutput: 'pack not found', once: true)
            ->on('restic repair index')
            ->on('restic prune')
            ->on('restic check')
            ->on('restic snapshots', output: $this->snapshotsJson())
            ->onContaining('--mode', output: '{"total_size":150}');

        $this->scripted($runner)->healthCheck($this->buildBackup());

        $this->assertSame(['restic check', 'restic repair index', 'restic prune', 'restic check', 'restic check'], \array_slice($runner->commands(), 0, 5));
    }

    public function testHealthCheckWithoutRepairThrowsOnCheckFailure(): void
    {
        $runner = new ScriptedProcessRunner()->on('restic check', successful: false, errorOutput: 'pack not found');

        $this->expectException(ProcessExecutionException::class);

        $this->scripted($runner)->healthCheck($this->buildBackup(), false);
    }

    public function testHealthCheckFailsWhenSnapshotListFails(): void
    {
        $runner = new ScriptedProcessRunner()->on('restic check')->on('restic snapshots', successful: false, errorOutput: 'unable to open config file');

        $this->expectException(ProcessExecutionException::class);

        $this->scripted($runner)->healthCheck($this->buildBackup());
    }

    public function testHealthCheckFailsOnEmptySnapshotList(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Cannot decode json : []');

        $this->scripted($this->healthyRunner(snapshots: '[]'))->healthCheck($this->buildBackup());
    }

    public function testHealthCheckFailsWhenLastSnapshotIsTooOld(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Last backup older than 24h');

        $this->scripted($this->healthyRunner(snapshots: $this->snapshotsJson('-3 days')))->healthCheck($this->buildBackup());
    }

    public function testHealthCheckFailsWhenStatsFailOrAreUnreadable(): void
    {
        foreach ([[false, ''], [true, 'null']] as [$successful, $output]) {
            $runner = new ScriptedProcessRunner()
                ->on('restic check')
                ->on('restic snapshots', output: $this->snapshotsJson())
                ->on('restic stats', successful: $successful, output: $output, errorOutput: 'stats failed');
            try {
                $this->scripted($runner)->healthCheck($this->buildBackup());
                $this->fail('Exception was not thrown');
            } catch (Exception) {
                $this->assertCount(3, $runner->calls);
            }
        }
    }

    public function testHealthCheckFailsUnderMinimumSize(): void
    {
        $backup = $this->buildBackup();
        $backup->getBackupConfiguration()->setMinimumBackupSize('150');

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Restic failed. Minimum backup size not met : 150B < 150B');

        $this->scripted($this->healthyRunner())->healthCheck($backup);
    }

    public function testHealthCheckRaisesExpectedMinimumWhenOversizedAndKeepsKnownSize(): void
    {
        $backup = $this->buildBackup()->setSize(77);
        $backup->getBackupConfiguration()->setMinimumBackupSize('100');

        $this->scripted($this->healthyRunner(latestSize: 201))->healthCheck($backup);

        $this->assertSame('150', $backup->getBackupConfiguration()->getMinimumBackupSize());
        $this->assertSame(77, $backup->getSize());
    }

    public function testRepairUnlocksStaleLockFirst(): void
    {
        $runner = new ScriptedProcessRunner()->on('restic');
        $backup = $this->buildBackup();

        $this->scripted($runner)->repair($backup, "repository is already locked by PID 1\nlock was created at 2026-01-01 00:00:00 (21h0m0.5s ago)");

        $this->assertSame(['restic unlock', 'restic repair index', 'restic prune', 'restic check'], $runner->commands());
        $this->assertContains(['error', 'Repository is locked since 21h0m0s'], $this->logsOf($backup));
    }

    public function testRepairKeepsRecentLock(): void
    {
        $runner = new ScriptedProcessRunner()->on('restic');

        $this->scripted($runner)->repair($this->buildBackup(), "repository is already locked by PID 1\nlock was created at 2026-01-01 00:00:00 (1h2m3.4s ago)");

        $this->assertSame(['restic repair index', 'restic prune', 'restic check'], $runner->commands());
    }

    public function testRepairStopsAtFirstFailingStep(): void
    {
        $runner = new ScriptedProcessRunner()->on('restic repair index', successful: false, errorOutput: 'index corrupted');

        $this->expectException(ProcessExecutionException::class);

        $this->scripted($runner)->repair($this->buildBackup());
    }

    private function buildBackup(): Backup
    {
        $storage = new Storage()
            ->setType(Storage::TYPE_RESTIC)
            ->setResticRepo('r')
            ->setResticPassword('p');

        $configuration = new BackupConfiguration()
            ->setName('cfg')
            ->setSlug('cfg')
            ->setStorage($storage)
            ->setType(BackupConfiguration::TYPE_MYSQL);

        return new Backup()
            ->setBackupConfiguration($configuration)
            ->setCreatedAt(new DateTime('2026-05-16'));
    }
}
