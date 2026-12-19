<?php

declare(strict_types=1);

namespace App\Tests\Backup\Source;

use App\Backup\Path\TemporaryPathResolver;
use App\Backup\Process\ProcessExecutionException;
use App\Backup\Source\SshfsSource;
use App\Backup\Ssh\SshKeyMaterializer;
use App\Backup\Ssh\SshOptionsBuilder;
use App\Backup\Storage\ResticStorageBackend;
use App\Backup\Storage\StorageBackendInterface;
use App\Backup\Storage\StorageBackendRegistry;
use App\Entity\BackupConfiguration;
use App\Tests\Backup\Support\BuildsSshBackups;
use App\Tests\Backup\Support\RecordsBackupLogs;
use App\Tests\Backup\Support\ScriptedProcessRunner;
use Exception;
use PHPUnit\Framework\TestCase;

final class SshfsSourceTest extends TestCase
{
    use BuildsSshBackups;
    use RecordsBackupLogs;

    private function buildSource(ScriptedProcessRunner $runner, ?StorageBackendRegistry $registry = null): SshfsSource
    {
        return new SshfsSource(
            $runner,
            $this->recordingBackupLogger(),
            new TemporaryPathResolver($this->workDir()),
            $registry ?? new StorageBackendRegistry([]),
            new SshOptionsBuilder(),
            new SshKeyMaterializer(),
        );
    }

    private function mountPoint(): string
    {
        return $this->workDir().'/web-files';
    }

    public function testSupportsOnlySshfs(): void
    {
        $source = $this->buildSource(new ScriptedProcessRunner());

        $this->assertTrue($source->supports(new BackupConfiguration()->setType(BackupConfiguration::TYPE_SSHFS)));
        $this->assertFalse($source->supports(new BackupConfiguration()->setType(BackupConfiguration::TYPE_SFTP)));
    }

    public function testDownloadSkipsMountWhenAlreadyMounted(): void
    {
        $runner = new ScriptedProcessRunner()->on('grep');
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SSHFS, $this->sshHost());

        $this->buildSource($runner)->download($backup);

        $this->assertCount(1, $runner->calls);
        $this->assertSame($this->mountPoint(), $runner->calls[0]['env']['DIRECTORY']);
        $this->assertContains(['notice', 'Already mounted'], $this->logsOf($backup));
    }

    public function testDownloadMountsReadOnlyWithKeyPasswordAndOptions(): void
    {
        $runner = new ScriptedProcessRunner(['PRIVATE_KEY_PATH'])->on('grep', successful: false)->on('echo')->on('sshfs');
        $host = $this->sshHost(privateKey: 'KEY', password: 'pw', sshOptions: '-o Compression=yes');
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SSHFS, $host);

        $this->buildSource($runner)->download($backup);

        $mount = $runner->calls[1];
        $this->assertStringStartsWith('echo "${SSHPASS}" |  sshfs', $mount['command']);
        $this->assertStringContainsString('-o IdentityFile="${PRIVATE_KEY_PATH}"', $mount['command']);
        $this->assertStringContainsString(' -o Compression=yes', $mount['command']);
        $this->assertStringContainsString('-o ro', $mount['command']);
        $this->assertSame('pw', $mount['env']['SSHPASS']);
        $this->assertSame($this->mountPoint(), $mount['env']['DESTINATION']);
        $this->assertSame("KEY\n", $mount['files']['PRIVATE_KEY_PATH']);
        $this->assertFileDoesNotExist((string) $mount['env']['PRIVATE_KEY_PATH']);
        $this->assertDirectoryExists($this->mountPoint());
        $this->assertContains(['notice', 'Mount done'], $this->logsOf($backup));
    }

    public function testDownloadWithoutKeyOrPasswordOmitsBoth(): void
    {
        $runner = new ScriptedProcessRunner()->on('grep', successful: false)->on('sshfs');
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SSHFS, $this->sshHost());

        $this->buildSource($runner)->download($backup);

        $this->assertStringNotContainsString('IdentityFile', $runner->calls[1]['command']);
        $this->assertStringNotContainsString('SSHPASS', $runner->calls[1]['command']);
    }

    public function testDownloadMountFailureThrows(): void
    {
        $runner = new ScriptedProcessRunner()->on('grep', successful: false)->on('sshfs', successful: false, errorOutput: 'read: Connection reset');
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SSHFS, $this->sshHost());

        $this->expectException(ProcessExecutionException::class);

        $this->buildSource($runner)->download($backup);
    }

    public function testIsDownloadCompleteMeansMounted(): void
    {
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SSHFS, $this->sshHost());

        $this->assertTrue($this->buildSource(new ScriptedProcessRunner()->on('grep'))->isDownloadComplete($backup));
        $this->assertFalse($this->buildSource(new ScriptedProcessRunner()->on('grep', successful: false))->isDownloadComplete($backup));
    }

    public function testUploadDelegatesToResticOrDoesNothing(): void
    {
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SSHFS, $this->sshHost());
        $restic = $this->createMock(ResticStorageBackend::class);
        $restic->method('supports')->willReturn(true);
        $restic->expects($this->once())
            ->method('uploadLocal')
            ->with($backup, $this->mountPoint(), ['host' => 'web-01', 'configuration' => 'web files']);
        $this->buildSource(new ScriptedProcessRunner(), new StorageBackendRegistry([$restic]))->upload($backup);

        $other = $this->createStub(StorageBackendInterface::class);
        $other->method('supports')->willReturn(true);
        $this->buildSource(new ScriptedProcessRunner(), new StorageBackendRegistry([$other]))->upload($backup);
        $this->assertSame([['info', 'download : Nothing to do']], $this->logsOf($backup));
    }

    public function testCleanupWithoutMountPointDoesNothing(): void
    {
        $runner = new ScriptedProcessRunner();
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SSHFS, $this->sshHost());

        $this->buildSource($runner)->cleanupLocal($backup);

        $this->assertSame([], $runner->calls);
        $this->assertTrue($this->buildSource($runner)->isLocallyCleaned($backup));
    }

    public function testCleanupUnmountsThenRemovesEmptyMountPoint(): void
    {
        mkdir($this->mountPoint());
        $runner = new ScriptedProcessRunner()->on('grep')->on('fusermount');
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SSHFS, $this->sshHost());
        $source = $this->buildSource($runner);

        $this->assertFalse($source->isLocallyCleaned($backup));
        $source->cleanupLocal($backup);

        $this->assertSame('fusermount -u "${DIRECTORY}"', $runner->calls[1]['command']);
        $this->assertDirectoryDoesNotExist($this->mountPoint());
        $this->assertTrue($source->isLocallyCleaned($backup));
    }

    public function testCleanupUnmountFailureThrows(): void
    {
        mkdir($this->mountPoint());
        $runner = new ScriptedProcessRunner()->on('grep')->on('fusermount', successful: false, errorOutput: 'device busy');

        $this->expectException(ProcessExecutionException::class);

        $this->buildSource($runner)->cleanupLocal($this->sshBackup(BackupConfiguration::TYPE_SSHFS, $this->sshHost()));
    }

    public function testCleanupRefusesToRemoveNonEmptyMountPoint(): void
    {
        mkdir($this->mountPoint());
        touch($this->mountPoint().'/still-mounted.txt');
        $runner = new ScriptedProcessRunner()->on('grep', successful: false);

        try {
            $this->buildSource($runner)->cleanupLocal($this->sshBackup(BackupConfiguration::TYPE_SSHFS, $this->sshHost()));
            $this->fail('Exception was not thrown');
        } catch (Exception $exception) {
            $this->assertSame(\sprintf('Error executing cleanup - %s directory is not empty', $this->mountPoint()), $exception->getMessage());
        }

        $this->assertFileExists($this->mountPoint().'/still-mounted.txt');
    }
}
