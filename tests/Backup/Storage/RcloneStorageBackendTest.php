<?php

declare(strict_types=1);

namespace App\Tests\Backup\Storage;

use App\Backup\Process\ProcessExecutionException;
use App\Backup\Storage\RcloneStorageBackend;
use App\Entity\Backup;
use App\Entity\BackupConfiguration;
use App\Entity\Storage;
use App\Tests\Backup\Support\RecordsBackupLogs;
use App\Tests\Backup\Support\ScriptedProcessRunner;
use DateTimeImmutable;
use Exception;
use PHPUnit\Framework\TestCase;

final class RcloneStorageBackendTest extends TestCase
{
    use RecordsBackupLogs;

    private function rcloneBackup(string $storageConfig = "[storage]\ntype = s3", ?string $backupDir = 'storage:/bucket/history', string $minimum = '100'): Backup
    {
        $configuration = new BackupConfiguration()
            ->setStorage(new Storage()->setType(Storage::TYPE_RCLONE)->setRcloneConfiguration($storageConfig))
            ->setRcloneConfiguration("[source]\ntype = sftp")
            ->setRemotePath('source:/data')
            ->setStorageSubPath('storage:/bucket/data')
            ->setRcloneBackupDir($backupDir)
            ->setMinimumBackupSize($minimum)
            ->setKeepDaily(7)
            ->setKeepWeekly(2);

        return new Backup()->setBackupConfiguration($configuration)->setCurrentPlace('health_check');
    }

    private function backend(ScriptedProcessRunner $runner): RcloneStorageBackend
    {
        return new RcloneStorageBackend($runner, $this->recordingBackupLogger());
    }

    private function daysAgo(int $days): string
    {
        return new DateTimeImmutable(\sprintf('-%d days', $days))->format('Y-m-d');
    }

    public function testSupportsOnlyRcloneStoragesAndHasNoInit(): void
    {
        $runner = new ScriptedProcessRunner();
        $backend = $this->backend($runner);

        $backend->initRepository($this->rcloneBackup());

        $this->assertTrue($backend->supports(new Storage()->setType(Storage::TYPE_RCLONE)));
        $this->assertFalse($backend->supports(new Storage()->setType(Storage::TYPE_KOPIA)));
        $this->assertSame([], $runner->calls);
    }

    public function testHealthCheckRunsCheckThenSizeWithMergedConfig(): void
    {
        $runner = new ScriptedProcessRunner(['RCLONE_CONFIG'])->on('rclone "${CHECK}"')->on('rclone size', output: '{"count":3,"bytes":150}');
        $backup = $this->rcloneBackup();

        $this->backend($runner)->healthCheck($backup);

        [$check, $size] = $runner->calls;
        $this->assertSame('check', $check['env']['CHECK']);
        $this->assertSame('source:/data', $check['env']['SOURCE_LOCATION']);
        $this->assertSame('storage:/bucket/data', $check['env']['REMOTE_STORAGE_LOCATION']);
        $this->assertSame("[storage]\ntype = s3\n[source]\ntype = sftp", $check['files']['RCLONE_CONFIG']);
        $this->assertSame(RcloneStorageBackend::CHECK_TIMEOUT, $size['timeout']);
        $this->assertFileDoesNotExist((string) $size['env']['RCLONE_CONFIG']);
        $this->assertSame(150, $backup->getSize());
        $this->assertSame('100', $backup->getBackupConfiguration()->getMinimumBackupSize());
    }

    public function testHealthCheckUsesCryptcheckForCryptRemotes(): void
    {
        $runner = new ScriptedProcessRunner()->on('rclone "${CHECK}"')->on('rclone size', output: '{"bytes":150}');

        $this->backend($runner)->healthCheck($this->rcloneBackup(storageConfig: "[storage]\n  type = crypt  "));

        $this->assertSame('cryptcheck', $runner->calls[0]['env']['CHECK']);
    }

    public function testHealthCheckCanSkipTheCheck(): void
    {
        $runner = new ScriptedProcessRunner()->on('rclone size', output: '{"bytes":150}');
        $backup = $this->rcloneBackup();
        $backup->getBackupConfiguration()->setSkipRcloneCheck(true);

        $this->backend($runner)->healthCheck($backup);

        $this->assertCount(1, $runner->calls);
        $this->assertContains(['notice', 'Skipping rclone check (skipRcloneCheck enabled on configuration)'], $this->logsOf($backup));
    }

    public function testHealthCheckFailsWhenCheckFails(): void
    {
        $runner = new ScriptedProcessRunner()->on('rclone "${CHECK}"', successful: false, errorOutput: '2 differences found');

        $this->expectException(ProcessExecutionException::class);

        $this->backend($runner)->healthCheck($this->rcloneBackup());
    }

    public function testHealthCheckFailsOnNullSizeOutput(): void
    {
        $runner = new ScriptedProcessRunner()->on('rclone "${CHECK}"')->on('rclone size', output: 'null');
        $backup = $this->rcloneBackup();

        try {
            $this->backend($runner)->healthCheck($backup);
            $this->fail('ProcessExecutionException was not thrown');
        } catch (ProcessExecutionException) {
            // Expected: the assertions below check what the failure left behind.
        }

        $this->assertContains(['error', 'Error executing rclone size - null - '], $this->logsOf($backup));
    }

    public function testHealthCheckFailsUnderMinimumSize(): void
    {
        $runner = new ScriptedProcessRunner()->on('rclone "${CHECK}"')->on('rclone size', output: '{"bytes":100}');

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Rclone failed. Minimum backup size not met : 100B < 100B');

        $this->backend($runner)->healthCheck($this->rcloneBackup());
    }

    public function testHealthCheckRaisesExpectedMinimumWhenOversized(): void
    {
        $runner = new ScriptedProcessRunner()->on('rclone "${CHECK}"')->on('rclone size', output: '{"bytes":201}');
        $backup = $this->rcloneBackup();

        $this->backend($runner)->healthCheck($backup);

        $this->assertSame('150', $backup->getBackupConfiguration()->getMinimumBackupSize());
    }

    public function testPruneWithoutBackupDirDoesNothing(): void
    {
        $runner = new ScriptedProcessRunner();

        $this->backend($runner)->prune($this->rcloneBackup(backupDir: null));
        $this->backend($runner)->prune($this->rcloneBackup(backupDir: ''));

        $this->assertSame([], $runner->calls);
    }

    public function testPruneStopsWhenBackupDirDoesNotExistYet(): void
    {
        $runner = new ScriptedProcessRunner()->on('rclone lsd', output: "          -1 2026-01-01 00:00:00        -1 other\n");
        $backup = $this->rcloneBackup();

        $this->backend($runner)->prune($backup);

        $this->assertCount(1, $runner->calls);
        $this->assertSame('storage:/bucket', $runner->calls[0]['env']['REMOTE_STORAGE_DIRECTORY']);
        $this->assertContains(['info', 'INFO executing backup storage:/bucket/history does not seems to exists'], $this->logsOf($backup));
    }

    public function testPruneDeletesOldFilesPurgesExpiredArchivesAndRemovesEmptyDirs(): void
    {
        $old = $this->daysAgo(20);
        $recent = $this->daysAgo(2);
        $runner = new ScriptedProcessRunner()
            ->on('rclone lsd', output: "          -1 2026-01-01 00:00:00        -1 history\n")
            ->on('rclone delete')
            ->on('rclone lsf', output: "{$old}/\n{$recent}/\nnot-a-date/\n2026-02-30/\n")
            ->on('rclone purge')
            ->on('rclone rmdirs');
        $backup = $this->rcloneBackup();

        $this->backend($runner)->prune($backup);

        $commands = array_map(static fn (string $command): string => strtok($command, ' "').' '.strtok(' "'), $runner->commands());
        $this->assertSame(['rclone lsd', 'rclone delete', 'rclone lsf', 'rclone purge', 'rclone rmdirs'], $commands);
        $this->assertSame('14', $runner->calls[1]['env']['KEEP_DAYS']);
        $this->assertSame('storage:/bucket/history/'.$old, $runner->calls[3]['env']['ARCHIVE_DIR']);
        $this->assertContains(['warning', 'Invalid date in directory name: 2026-02-30'], $this->logsOf($backup));
        $this->assertContains(['info', 'Successfully deleted archive directory: '.$old], $this->logsOf($backup));
    }

    public function testPruneDefaultsToSevenDaysAndToleratesArchiveFailures(): void
    {
        $runner = new ScriptedProcessRunner()
            ->on('rclone lsd', output: "          -1 2026-01-01 00:00:00        -1 history\n")
            ->on('rclone delete')
            ->on('rclone lsf', output: $this->daysAgo(30)."/\n")
            ->on('rclone purge', successful: false, errorOutput: 'directory not found')
            ->on('rclone rmdirs');
        $backup = $this->rcloneBackup();
        $backup->getBackupConfiguration()->setKeepDaily(0)->setKeepWeekly(0);

        $this->backend($runner)->prune($backup);

        $this->assertSame('7', $runner->calls[1]['env']['KEEP_DAYS']);
        $this->assertContains(['warning', 'Both keepDaily and keepWeekly are 0. Using default retention of 7 days.'], $this->logsOf($backup));
        $this->assertContains('warning', array_slice($this->levelsOf($backup), -6));
        $this->assertStringStartsWith('rclone rmdirs', $runner->commands()[4]);
    }

    public function testPruneContinuesWhenArchiveListingFails(): void
    {
        $runner = new ScriptedProcessRunner()
            ->on('rclone lsd', output: "          -1 2026-01-01 00:00:00        -1 history\n")
            ->on('rclone delete')
            ->on('rclone lsf', successful: false, errorOutput: 'timeout')
            ->on('rclone rmdirs');
        $backup = $this->rcloneBackup();

        $this->backend($runner)->prune($backup);

        $this->assertContains(['warning', 'Failed to list archive directories: timeout'], $this->logsOf($backup));
        $this->assertCount(4, $runner->calls);
    }
}
