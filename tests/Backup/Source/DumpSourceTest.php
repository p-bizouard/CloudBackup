<?php

declare(strict_types=1);

namespace App\Tests\Backup\Source;

use DateTimeImmutable;
use App\Backup\Storage\StorageBackendInterface;
use App\Backup\Logging\BackupLogger;
use App\Backup\Path\TemporaryPathResolver;
use App\Backup\Process\ProcessExecutionException;
use App\Backup\Process\ProcessOutcome;
use App\Backup\Process\ProcessRunnerInterface;
use App\Backup\Source\DumpSource;
use App\Backup\Ssh\SshKeyMaterializer;
use App\Backup\Ssh\SshOptionsBuilder;
use App\Backup\Storage\ResticStorageBackend;
use App\Backup\Storage\StorageBackendRegistry;
use App\Entity\Backup;
use App\Entity\BackupConfiguration;
use App\Entity\Storage;
use App\Tests\Backup\Support\BuildsSshBackups;
use App\Tests\Backup\Support\RecordsBackupLogs;
use App\Tests\Backup\Support\ScriptedProcessRunner;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DumpSourceTest extends TestCase
{
    use BuildsSshBackups;
    use RecordsBackupLogs;

    public function testSupportsAllDumpTypes(): void
    {
        $source = $this->buildSource(
            $this->createMock(ProcessRunnerInterface::class),
            $this->createMock(BackupLogger::class),
            $this->createMock(StorageBackendRegistry::class),
        );

        foreach (DumpSource::SUPPORTED_TYPES as $type) {
            $configuration = new BackupConfiguration()->setType($type);
            self::assertTrue($source->supports($configuration), $type);
        }

        self::assertFalse($source->supports(new BackupConfiguration()->setType(BackupConfiguration::TYPE_RCLONE)));
    }

    public function testDownloadWithoutHostUsesLocalShell(): void
    {
        $runner = $this->createMock(ProcessRunnerInterface::class);
        $runner->expects($this->once())
            ->method('runShell')
            ->willReturnCallback(function (string $command, array $env): ProcessOutcome {
                self::assertStringStartsWith('sh -c "${DUMP_COMMAND}"', $command);
                self::assertSame('mysqldump db', $env['DUMP_COMMAND']);

                return new ProcessOutcome(true, '', '', 0, $command);
            });

        $tempDir = sys_get_temp_dir();
        $pathResolver = new TemporaryPathResolver($tempDir);

        $source = new DumpSource(
            $runner,
            $this->createMock(BackupLogger::class),
            $pathResolver,
            $this->createMock(StorageBackendRegistry::class),
            new SshOptionsBuilder(),
            new SshKeyMaterializer(),
        );

        $configuration = new BackupConfiguration()
            ->setName('db')
            ->setSlug('db')
            ->setType(BackupConfiguration::TYPE_MYSQL)
            ->setDumpCommand('mysqldump db')
            ->setCustomExtension('sql');
        $backup = new Backup()
            ->setBackupConfiguration($configuration)
            ->setCreatedAt(new DateTimeImmutable('2026-05-16'));

        $destination = $pathResolver->resolve($backup);
        @unlink($destination);
        file_put_contents($destination, 'fake-dump-bytes');

        try {
            $source->download($backup);
            self::assertSame(\strlen('fake-dump-bytes'), $backup->getSize());
        } finally {
            @unlink($destination);
        }
    }

    public function testDownloadThrowsWhenProcessFails(): void
    {
        $runner = $this->createMock(ProcessRunnerInterface::class);
        $runner->method('runShell')->willReturn(new ProcessOutcome(false, '', 'no perms', 1, 'sh -c'));

        $source = $this->buildSource($runner, $this->createMock(BackupLogger::class), $this->createMock(StorageBackendRegistry::class));

        $configuration = new BackupConfiguration()
            ->setName('db')
            ->setSlug('db')
            ->setType(BackupConfiguration::TYPE_MYSQL)
            ->setDumpCommand('mysqldump db');
        $backup = new Backup()
            ->setBackupConfiguration($configuration)
            ->setCreatedAt(new DateTimeImmutable('2026-05-16'));

        $this->expectException(ProcessExecutionException::class);
        $source->download($backup);
    }

    public function testUploadDelegatesToResticBackendWithTags(): void
    {
        $resticBackend = $this->createMock(ResticStorageBackend::class);
        $resticBackend->method('supports')->willReturn(true);
        $resticBackend->expects($this->once())
            ->method('uploadLocal')
            ->with(
                $this->isInstanceOf(Backup::class),
                $this->isString(),
                self::callback(static fn (array $tags): bool => 'direct' === $tags['host'] && 'cfg' === $tags['configuration']),
            );

        $registry = $this->createMock(StorageBackendRegistry::class);
        $registry->method('forStorage')->willReturn($resticBackend);

        $source = $this->buildSource(
            $this->createMock(ProcessRunnerInterface::class),
            $this->createMock(BackupLogger::class),
            $registry,
        );

        $storage = new Storage()->setType(Storage::TYPE_RESTIC);
        $configuration = new BackupConfiguration()
            ->setName('cfg')
            ->setSlug('cfg')
            ->setStorage($storage)
            ->setType(BackupConfiguration::TYPE_MYSQL);
        $backup = new Backup()
            ->setBackupConfiguration($configuration)
            ->setCreatedAt(new DateTimeImmutable('2026-05-16'));

        $source->upload($backup);
    }

    public function testUploadOnNonResticBackendIsNoop(): void
    {
        $registry = $this->createMock(StorageBackendRegistry::class);
        $registry->method('forStorage')->willReturn(new class implements StorageBackendInterface {
            public function supports(Storage $storage): bool
            {
                return true;
            }

            public function initRepository(Backup $backup): void
            {
            }

            public function healthCheck(Backup $backup, bool $tryRepair = true): void
            {
            }

            public function prune(Backup $backup): void
            {
            }
        });

        $source = $this->buildSource(
            $this->createMock(ProcessRunnerInterface::class),
            $this->createMock(BackupLogger::class),
            $registry,
        );

        $storage = new Storage()->setType(Storage::TYPE_RCLONE);
        $configuration = new BackupConfiguration()
            ->setName('cfg')
            ->setSlug('cfg')
            ->setStorage($storage)
            ->setType(BackupConfiguration::TYPE_MYSQL);
        $backup = new Backup()
            ->setBackupConfiguration($configuration)
            ->setCreatedAt(new DateTimeImmutable('2026-05-16'));

        $source->upload($backup);
        // Reaching here means the source did not delegate when the backend is wrong.
        $this->addToAssertionCount(1);
    }

    private function scriptedSource(ScriptedProcessRunner $runner, ?StorageBackendRegistry $registry = null): DumpSource
    {
        return new DumpSource(
            $runner,
            $this->recordingBackupLogger(),
            new TemporaryPathResolver($this->workDir()),
            $registry ?? new StorageBackendRegistry([]),
            new SshOptionsBuilder(),
            new SshKeyMaterializer(),
        );
    }

    private function dumpPath(): string
    {
        return $this->workDir().'/web-files.dump';
    }

    public function testDownloadOverSshPipesCompressedDumpWithKeyPasswordAndOptions(): void
    {
        file_put_contents($this->dumpPath(), str_repeat('x', 2048));
        $runner = new ScriptedProcessRunner(['PRIVATE_KEY_PATH'])->on('sshpass', output: 'dumped');
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SSH_CMD, $this->sshHost(privateKey: 'KEY', password: 'pw', port: 2222, sshOptions: '-o ConnectTimeout=5'));
        $backup->getBackupConfiguration()->setDumpCommand('tar c /etc');

        $this->scriptedSource($runner)->download($backup);

        $call = $runner->calls[0];
        $this->assertSame('sshpass -p ${SSHPASS} ssh "${LOGIN}@${IP}" -p "${PORT}" -o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null -o ConnectTimeout=5 -i ${PRIVATE_KEY_PATH} "${DUMP_COMMAND} | gzip -9" | gunzip > "${DESTINATION}"', $call['command']);
        $this->assertSame(2222, $call['env']['PORT']);
        $this->assertSame('tar c /etc', $call['env']['DUMP_COMMAND']);
        $this->assertSame($this->dumpPath(), $call['env']['DESTINATION']);
        $this->assertSame("KEY\n", $call['files']['PRIVATE_KEY_PATH']);
        $this->assertFileDoesNotExist((string) $call['env']['PRIVATE_KEY_PATH']);
        $this->assertSame(DumpSource::DUMP_TIMEOUT, $call['timeout']);
        $this->assertSame(2048, $backup->getSize());
        $this->assertContains(['info', 'Backup size : 2kB'], $this->logsOf($backup));
    }

    public function testDownloadOverSshWithoutCredentialsUsesDefaultPort(): void
    {
        file_put_contents($this->dumpPath(), 'x');
        $runner = new ScriptedProcessRunner()->on('ssh');
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SSH_CMD, $this->sshHost());

        $this->scriptedSource($runner)->download($backup);

        $this->assertSame(22, $runner->calls[0]['env']['PORT']);
        $this->assertNull($runner->calls[0]['env']['PRIVATE_KEY_PATH']);
        $this->assertStringNotContainsString('-i ', $runner->calls[0]['command']);
    }

    public function testIsDownloadCompleteComparesSizeWithMinimum(): void
    {
        $source = $this->scriptedSource(new ScriptedProcessRunner());
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SSH_CMD, $this->sshHost());
        $backup->getBackupConfiguration()->setMinimumBackupSize('10');

        $this->assertFalse($source->isDownloadComplete($backup->setSize(9)));
        $this->assertTrue($source->isDownloadComplete($backup->setSize(10)));
        $this->assertSame(['warning', 'notice'], $this->levelsOf($backup));
        $this->assertStringStartsWith('Backup not downloaded : ', (string) $this->logsOf($backup)[0][1]);
    }

    public function testUploadTagsDirectWhenThereIsNoHost(): void
    {
        $backup = $this->sshBackup(BackupConfiguration::TYPE_MYSQL, $this->sshHost());
        $backup->getBackupConfiguration()->setHost(null);
        $restic = $this->createMock(ResticStorageBackend::class);
        $restic->method('supports')->willReturn(true);
        $restic->expects($this->once())
            ->method('uploadLocal')
            ->with($backup, $this->workDir().'/web-files.sql', ['host' => 'direct', 'configuration' => 'web files']);

        $this->scriptedSource(new ScriptedProcessRunner(), new StorageBackendRegistry([$restic]))->upload($backup);
    }

    public function testCleanupRemovesDumpWithoutRemoteCommandForDatabaseTypes(): void
    {
        file_put_contents($this->workDir().'/web-files.sql', 'x');
        $runner = new ScriptedProcessRunner();
        $backup = $this->sshBackup(BackupConfiguration::TYPE_MYSQL, $this->sshHost());
        $backup->getBackupConfiguration()->setRemoteCleanCommand('rm -f /tmp/dump.sql');
        $source = $this->scriptedSource($runner);

        $this->assertFalse($source->isLocallyCleaned($backup));
        $source->cleanupLocal($backup);

        $this->assertTrue($source->isLocallyCleaned($backup));
        $this->assertSame([], $runner->calls);
    }

    public function testCleanupRunsRemoteCleanCommandForSshCommands(): void
    {
        $runner = new ScriptedProcessRunner(['PRIVATE_KEY_PATH'])->on('sshpass', output: 'cleaned');
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SSH_CMD, $this->sshHost(privateKey: 'KEY', password: 'pw'));
        $backup->getBackupConfiguration()->setRemoteCleanCommand('rm -f /tmp/dump.tar');

        $this->scriptedSource($runner)->cleanupLocal($backup);

        $this->assertStringEndsWith('-i ${PRIVATE_KEY_PATH} "${REMOTE_CLEAN_COMMAND}"', $runner->calls[0]['command']);
        $this->assertSame('rm -f /tmp/dump.tar', $runner->calls[0]['env']['REMOTE_CLEAN_COMMAND']);
        $this->assertFileDoesNotExist((string) $runner->calls[0]['env']['PRIVATE_KEY_PATH']);
        $this->assertContains(['notice', 'Remote cleanup done'], $this->logsOf($backup));
    }

    public function testCleanupSkipsEmptyRemoteCleanCommand(): void
    {
        $runner = new ScriptedProcessRunner();
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SSH_CMD, $this->sshHost());
        $backup->getBackupConfiguration()->setRemoteCleanCommand('');

        $this->scriptedSource($runner)->cleanupLocal($backup);

        $this->assertSame([], $runner->calls);
    }

    public function testRemoteCleanRequiresAHost(): void
    {
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SSH_CMD, $this->sshHost());
        $backup->getBackupConfiguration()->setHost(null)->setRemoteCleanCommand('rm -f /tmp/dump.tar');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Remote cleanup requires a host on the backup configuration');

        $this->scriptedSource(new ScriptedProcessRunner())->cleanupLocal($backup);
    }

    public function testRemoteCleanFailureThrows(): void
    {
        $runner = new ScriptedProcessRunner()->on('ssh', successful: false, errorOutput: 'Permission denied');
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SSH_CMD, $this->sshHost());
        $backup->getBackupConfiguration()->setRemoteCleanCommand('rm -f /tmp/dump.tar');

        $this->expectException(ProcessExecutionException::class);

        $this->scriptedSource($runner)->cleanupLocal($backup);
    }

    private function buildSource(
        ProcessRunnerInterface $runner,
        BackupLogger $logger,
        StorageBackendRegistry $registry,
    ): DumpSource {
        return new DumpSource(
            $runner,
            $logger,
            new TemporaryPathResolver(sys_get_temp_dir()),
            $registry,
            new SshOptionsBuilder(),
            new SshKeyMaterializer(),
        );
    }
}
