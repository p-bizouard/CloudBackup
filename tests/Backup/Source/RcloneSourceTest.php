<?php

declare(strict_types=1);

namespace App\Tests\Backup\Source;

use App\Backup\Path\TemporaryPathResolver;
use App\Backup\Process\ProcessExecutionException;
use App\Backup\Process\ProcessOutcome;
use App\Backup\Process\ProcessRunnerInterface;
use App\Backup\Source\RcloneSource;
use App\Backup\Storage\RcloneStorageBackend;
use App\Backup\Storage\StorageBackendRegistry;
use App\Entity\Backup;
use App\Entity\BackupConfiguration;
use App\Entity\Storage;
use App\Tests\Backup\Support\RecordsBackupLogs;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RcloneSourceTest extends TestCase
{
    use RecordsBackupLogs;

    /** @var array<string, scalar|null> */
    private array $capturedEnv = [];
    private ?string $capturedConfig = null;

    private function buildSource(ProcessOutcome $outcome): RcloneSource
    {
        $runner = $this->createMock(ProcessRunnerInterface::class);
        $runner->expects($this->once())
            ->method('runShell')
            ->with($this->stringStartsWith('rclone sync'), $this->anything(), RcloneStorageBackend::UPLOAD_TIMEOUT)
            ->willReturnCallback(function (string $command, array $env) use ($outcome): ProcessOutcome {
                $this->capturedEnv = $env;
                $this->capturedConfig = file_get_contents((string) $env['RCLONE_CONFIG']) ?: null;

                return $outcome;
            });

        return new RcloneSource($runner, $this->recordingBackupLogger(), new TemporaryPathResolver(sys_get_temp_dir()), new StorageBackendRegistry([]));
    }

    private function buildBackup(?string $stdErrIgnore = null): Backup
    {
        $configuration = new BackupConfiguration()
            ->setType(BackupConfiguration::TYPE_RCLONE)
            ->setStorage(new Storage()->setRcloneConfiguration('[storage]'))
            ->setRcloneConfiguration('[source]')
            ->setRemotePath('source:/data')
            ->setStorageSubPath('storage:/bucket/data')
            ->setRcloneBackupDir('storage:/bucket/history')
            ->setRcloneFlags('--transfers 4')
            ->setStdErrIgnore($stdErrIgnore);

        return new Backup()->setBackupConfiguration($configuration)->setCurrentPlace('upload');
    }

    public function testSupportsOnlyRclone(): void
    {
        $source = new RcloneSource($this->createStub(ProcessRunnerInterface::class), $this->recordingBackupLogger(), new TemporaryPathResolver(sys_get_temp_dir()), new StorageBackendRegistry([]));

        $this->assertTrue($source->supports(new BackupConfiguration()->setType(BackupConfiguration::TYPE_RCLONE)));
        $this->assertFalse($source->supports(new BackupConfiguration()->setType(BackupConfiguration::TYPE_SFTP)));
    }

    public function testDownloadAndCleanupDoNothing(): void
    {
        $runner = $this->createMock(ProcessRunnerInterface::class);
        $runner->expects($this->never())->method('runShell');
        $source = new RcloneSource($runner, $this->recordingBackupLogger(), new TemporaryPathResolver(sys_get_temp_dir()), new StorageBackendRegistry([]));
        $backup = new Backup()->setCurrentPlace('download');

        $source->download($backup);
        $source->cleanupLocal($backup);

        $this->assertSame([['info', 'download : Nothing to do']], $this->logsOf($backup));
    }

    public function testUploadSyncsWithMergedConfigAndDailyBackupDirThenRemovesConfig(): void
    {
        $backup = $this->buildBackup();

        $this->buildSource(new ProcessOutcome(true, 'Transferred: 3 files', '', 0, 'rclone sync'))->upload($backup);

        $this->assertSame('source:/data', $this->capturedEnv['SOURCE_LOCATION']);
        $this->assertSame('storage:/bucket/data', $this->capturedEnv['REMOTE_STORAGE_LOCATION']);
        $this->assertSame('storage:/bucket/history/'.date('Y-m-d'), $this->capturedEnv['REMOTE_STORAGE_BACKUP']);
        $this->assertSame('--transfers 4', $this->capturedEnv['RCLONE_FLAGS']);
        $this->assertSame("[storage]\n[source]", $this->capturedConfig);
        $this->assertFileDoesNotExist((string) $this->capturedEnv['RCLONE_CONFIG']);
        $this->assertSame(['info', 'info'], $this->levelsOf($backup));
        $this->assertStringNotContainsString('<br', (string) $this->logsOf($backup)[0][1]);
        $this->assertSame(['info', 'Transferred: 3 files'], $this->logsOf($backup)[1]);
    }

    public function testUploadFailureThrowsAndLogsError(): void
    {
        $backup = $this->buildBackup();

        try {
            $this->buildSource(new ProcessOutcome(false, '', 'permission denied', 1, 'rclone sync'))->upload($backup);
            $this->fail('ProcessExecutionException was not thrown');
        } catch (ProcessExecutionException) {
            // Expected: the assertions below check what the failure left behind.
        }

        $this->assertSame(['error', 'Error executing backup - rclone sync - permission denied'], $this->logsOf($backup)[1]);
        $this->assertFileDoesNotExist((string) $this->capturedEnv['RCLONE_CONFIG']);
    }

    public function testUploadFailureFullyMatchedByStdErrIgnoreIsOnlyAWarning(): void
    {
        $backup = $this->buildBackup('/^.*vanished during sync.*$/m');

        $this->buildSource(new ProcessOutcome(false, '', "file a vanished during sync\nfile b vanished during sync\n", 1, 'rclone sync'))->upload($backup);

        $this->assertSame(['info', 'warning'], $this->levelsOf($backup));
    }

    public function testUploadFailurePartlyMatchedByStdErrIgnoreStillThrows(): void
    {
        $backup = $this->buildBackup('/^.*vanished during sync.*$/m');

        $this->expectException(ProcessExecutionException::class);

        $this->buildSource(new ProcessOutcome(false, '', "file a vanished during sync\nquota exceeded\n", 1, 'rclone sync'))->upload($backup);
    }

    public function testUploadFailureWithInvalidStdErrIgnoreRegexThrowsInvalidArgument(): void
    {
        $backup = $this->buildBackup('/unclosed(');

        try {
            @$this->buildSource(new ProcessOutcome(false, '', 'boom', 1, 'rclone sync'))->upload($backup);
            $this->fail('InvalidArgumentException was not thrown');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringStartsWith('Invalid stdErrIgnore regex `/unclosed(`', $exception->getMessage());
        }

        $this->assertSame('error', $this->levelsOf($backup)[1]);
    }
}
