<?php

declare(strict_types=1);

namespace App\Tests\Backup\Source;

use App\Backup\Path\TemporaryPathResolver;
use App\Backup\Process\ProcessExecutionException;
use App\Backup\Source\SftpSource;
use App\Backup\Ssh\SshKeyMaterializer;
use App\Backup\Storage\ResticStorageBackend;
use App\Backup\Storage\StorageBackendInterface;
use App\Backup\Storage\StorageBackendRegistry;
use App\Entity\BackupConfiguration;
use App\Tests\Backup\Support\BuildsSshBackups;
use App\Tests\Backup\Support\RecordsBackupLogs;
use App\Tests\Backup\Support\ScriptedProcessRunner;
use PHPUnit\Framework\TestCase;

final class SftpSourceTest extends TestCase
{
    use BuildsSshBackups;
    use RecordsBackupLogs;

    private function buildSource(ScriptedProcessRunner $runner, ?StorageBackendRegistry $registry = null): SftpSource
    {
        return new SftpSource(
            $runner,
            $this->recordingBackupLogger(),
            new TemporaryPathResolver($this->workDir()),
            $registry ?? new StorageBackendRegistry([]),
            new SshKeyMaterializer(),
        );
    }

    public function testSupportsOnlySftp(): void
    {
        $source = $this->buildSource(new ScriptedProcessRunner());

        $this->assertTrue($source->supports(new BackupConfiguration()->setType(BackupConfiguration::TYPE_SFTP)));
        $this->assertFalse($source->supports(new BackupConfiguration()->setType(BackupConfiguration::TYPE_SSHFS)));
    }

    public function testDownloadWithPrivateKeyRunsSftpThenMeasuresSizeAndRemovesKey(): void
    {
        $runner = new ScriptedProcessRunner(['PRIVATE_KEY_PATH'])->on('sftp', output: 'Fetching /var/www')->on('du', output: "4096\n");
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SFTP, $this->sshHost(privateKey: 'KEY', port: 2222));

        $this->buildSource($runner)->download($backup);

        [$sftp, $du] = $runner->calls;
        $this->assertStringContainsString('-i ${PRIVATE_KEY_PATH}', $sftp['command']);
        $this->assertSame(SftpSource::MOUNT_TIMEOUT, $sftp['timeout']);
        $this->assertSame(2222, $sftp['env']['PORT']);
        $this->assertSame('backup', $sftp['env']['LOGIN']);
        $this->assertSame('127.0.0.1', $sftp['env']['IP']);
        $this->assertSame('/var/www', $sftp['env']['REMOTE_DIRECTORY']);
        $this->assertSame($this->workDir().'/web-files', $sftp['env']['BACKUP_DESTINATION']);
        $this->assertSame("KEY\n", $sftp['files']['PRIVATE_KEY_PATH']);
        $this->assertFileDoesNotExist((string) $sftp['env']['PRIVATE_KEY_PATH']);
        $this->assertSame(SftpSource::DOWNLOAD_SIZE_TIMEOUT, $du['timeout']);
        $this->assertSame(4096, $backup->getSize());
        $this->assertContains(['notice', 'Download done'], $this->logsOf($backup));
    }

    public function testDownloadWithoutKeyUsesDefaultPort(): void
    {
        $runner = new ScriptedProcessRunner()->on('sftp')->on('du', output: '0');
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SFTP, $this->sshHost());

        $this->buildSource($runner)->download($backup);

        $this->assertStringNotContainsString('-i ', $runner->calls[0]['command']);
        $this->assertNull($runner->calls[0]['env']['PRIVATE_KEY_PATH']);
        $this->assertSame(22, $runner->calls[0]['env']['PORT']);
    }

    public function testDownloadFailureThrowsBeforeMeasuringAndStillRemovesKey(): void
    {
        $runner = new ScriptedProcessRunner()->on('sftp', successful: false, errorOutput: 'Connection refused');
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SFTP, $this->sshHost(privateKey: 'KEY'));

        try {
            $this->buildSource($runner)->download($backup);
            $this->fail('ProcessExecutionException was not thrown');
        } catch (ProcessExecutionException) {
            // Expected: the assertions below check what the failure left behind.
        }

        $this->assertCount(1, $runner->calls);
        $this->assertFileDoesNotExist((string) $runner->calls[0]['env']['PRIVATE_KEY_PATH']);
        $this->assertContains(['error', 'Error executing download - exec dump command - Connection refused'], $this->logsOf($backup));
    }

    public function testSizeMeasurementFailureThrows(): void
    {
        $runner = new ScriptedProcessRunner()->on('sftp')->on('du', successful: false, errorOutput: 'No such file');
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SFTP, $this->sshHost());

        $this->expectException(ProcessExecutionException::class);

        $this->buildSource($runner)->download($backup);
    }

    public function testIsDownloadCompleteComparesSizeWithMinimum(): void
    {
        $source = $this->buildSource(new ScriptedProcessRunner());
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SFTP, $this->sshHost());
        $backup->getBackupConfiguration()->setMinimumBackupSize('1000');

        $backup->setSize(999);
        $this->assertFalse($source->isDownloadComplete($backup));

        $backup->setSize(1000);
        $this->assertTrue($source->isDownloadComplete($backup));

        $this->assertSame(['warning', 'notice'], $this->levelsOf($backup));
        $this->assertStringStartsWith('Backup not downloaded : ', (string) $this->logsOf($backup)[0][1]);
    }

    public function testUploadDelegatesToResticWithHostAndConfigurationTags(): void
    {
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SFTP, $this->sshHost());
        $restic = $this->createMock(ResticStorageBackend::class);
        $restic->method('supports')->willReturn(true);
        $restic->expects($this->once())
            ->method('uploadLocal')
            ->with($backup, $this->workDir().'/web-files', ['host' => 'web-01', 'configuration' => 'web files']);

        $this->buildSource(new ScriptedProcessRunner(), new StorageBackendRegistry([$restic]))->upload($backup);
    }

    public function testUploadOnNonResticBackendDoesNothing(): void
    {
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SFTP, $this->sshHost());
        $backend = $this->createStub(StorageBackendInterface::class);
        $backend->method('supports')->willReturn(true);

        $this->buildSource(new ScriptedProcessRunner(), new StorageBackendRegistry([$backend]))->upload($backup);

        $this->assertSame([['info', 'download : Nothing to do']], $this->logsOf($backup));
    }

    public function testCleanupRemovesDownloadedDirectoryOnlyWhenComplete(): void
    {
        $source = $this->buildSource(new ScriptedProcessRunner());
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SFTP, $this->sshHost());
        $backup->getBackupConfiguration()->setMinimumBackupSize('10');
        mkdir($this->workDir().'/web-files');
        touch($this->workDir().'/web-files/index.php');

        $backup->setSize(5);
        $source->cleanupLocal($backup);
        $this->assertFalse($source->isLocallyCleaned($backup));

        $backup->setSize(10);
        $source->cleanupLocal($backup);
        $this->assertTrue($source->isLocallyCleaned($backup));
    }
}
