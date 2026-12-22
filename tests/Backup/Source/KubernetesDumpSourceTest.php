<?php

declare(strict_types=1);

namespace App\Tests\Backup\Source;

use App\Backup\Path\TemporaryPathResolver;
use App\Backup\Process\ProcessExecutionException;
use App\Backup\Process\ProcessOutcome;
use App\Backup\Process\ProcessRunnerInterface;
use App\Backup\Source\KubernetesDumpSource;
use App\Backup\Storage\ResticStorageBackend;
use App\Backup\Storage\StorageBackendInterface;
use App\Backup\Storage\StorageBackendRegistry;
use App\Entity\Backup;
use App\Entity\BackupConfiguration;
use App\Entity\Kubeconfig;
use App\Entity\Storage;
use App\Tests\Backup\Support\BuildsSshBackups;
use App\Tests\Backup\Support\RecordsBackupLogs;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class KubernetesDumpSourceTest extends TestCase
{
    use BuildsSshBackups;
    use RecordsBackupLogs;

    /** @var array<string, scalar|null> */
    private array $capturedEnv = [];
    private ?string $capturedKubeconfig = null;

    private function runnerWriting(string $dump, bool $successful = true): ProcessRunnerInterface
    {
        $runner = $this->createMock(ProcessRunnerInterface::class);
        $runner->expects($this->once())
            ->method('runShell')
            ->with($this->stringStartsWith('kubectl --kubeconfig'), $this->anything(), KubernetesDumpSource::DUMP_TIMEOUT)
            ->willReturnCallback(function (string $command, array $env) use ($dump, $successful): ProcessOutcome {
                $this->capturedEnv = $env;
                $this->capturedKubeconfig = (string) file_get_contents((string) $env['KUBECONFIG_PATH']);
                if ($successful) {
                    file_put_contents((string) $env['DESTINATION'], $dump);
                }

                return new ProcessOutcome($successful, '', $successful ? '' : 'pods "db-0" not found', $successful ? 0 : 1, $command);
            });

        return $runner;
    }

    private function buildSource(ProcessRunnerInterface $runner, ?StorageBackendRegistry $registry = null): KubernetesDumpSource
    {
        return new KubernetesDumpSource($runner, $this->recordingBackupLogger(), new TemporaryPathResolver($this->workDir()), $registry ?? new StorageBackendRegistry([]));
    }

    private function kubeBackup(?Kubeconfig $kubeconfig = null): Backup
    {
        $configuration = new BackupConfiguration()
            ->setName('db dump')
            ->setSlug('db-dump')
            ->setType(BackupConfiguration::TYPE_KUBECONFIG)
            ->setKubeconfig($kubeconfig ?? new Kubeconfig()->setName('prod-cluster')->setKubeconfig("apiVersion: v1\r\nkind: Config"))
            ->setKubeNamespace('data')
            ->setKubeResource('pod/db-0')
            ->setDumpCommand('pg_dumpall')
            ->setCustomExtension('sql')
            ->setMinimumBackupSize('4')
            ->setStorage(new Storage()->setType(Storage::TYPE_RESTIC));

        $backup = new Backup()->setBackupConfiguration($configuration)->setCurrentPlace('download');
        $backup->setCreatedAt(new DateTimeImmutable('2026-02-03'));

        return $backup;
    }

    private function dumpPath(): string
    {
        return $this->workDir().'/db-dump.sql';
    }

    public function testSupportsOnlyKubeconfig(): void
    {
        $source = $this->buildSource($this->createStub(ProcessRunnerInterface::class));

        $this->assertTrue($source->supports(new BackupConfiguration()->setType(BackupConfiguration::TYPE_KUBECONFIG)));
        $this->assertFalse($source->supports(new BackupConfiguration()->setType(BackupConfiguration::TYPE_POSTGRESQL)));
    }

    public function testDownloadExecsDumpIntoDestinationAndRecordsSize(): void
    {
        $backup = $this->kubeBackup();

        $this->buildSource($this->runnerWriting('-- dump --'))->download($backup);

        $this->assertSame('data', $this->capturedEnv['KUBE_NAMESPACE']);
        $this->assertSame('pod/db-0', $this->capturedEnv['KUBE_RESOURCE']);
        $this->assertSame('pg_dumpall', $this->capturedEnv['DUMP_COMMAND']);
        $this->assertSame($this->dumpPath(), $this->capturedEnv['DESTINATION']);
        $this->assertSame("apiVersion: v1\nkind: Config\n", $this->capturedKubeconfig);
        $this->assertFileDoesNotExist((string) $this->capturedEnv['KUBECONFIG_PATH']);
        $this->assertSame(10, $backup->getSize());
        $this->assertContains(['info', 'Backup size : 10B'], $this->logsOf($backup));
        $this->assertContains(['notice', 'Dump done'], $this->logsOf($backup));
    }

    public function testDownloadFailureThrowsAndRemovesKubeconfig(): void
    {
        $backup = $this->kubeBackup();

        try {
            $this->buildSource($this->runnerWriting('', successful: false))->download($backup);
            $this->fail('ProcessExecutionException was not thrown');
        } catch (ProcessExecutionException) {
            // Expected: the assertions below check what the failure left behind.
        }

        $this->assertFileDoesNotExist((string) $this->capturedEnv['KUBECONFIG_PATH']);
        $this->assertNull($backup->getSize());
        $this->assertContains(['error', 'Error executing download - exec dump command - pods "db-0" not found'], $this->logsOf($backup));
    }

    public function testIsDownloadCompleteComparesSizeWithMinimum(): void
    {
        $source = $this->buildSource($this->createStub(ProcessRunnerInterface::class));
        $backup = $this->kubeBackup();

        $this->assertFalse($source->isDownloadComplete($backup->setSize(3)));
        $this->assertTrue($source->isDownloadComplete($backup->setSize(4)));

        $this->assertSame(['warning', 'notice'], $this->levelsOf($backup));
        $this->assertStringStartsWith('Backup not downloaded : ', (string) $this->logsOf($backup)[0][1]);
    }

    public function testUploadTagsWithKubeconfigNameOrDirect(): void
    {
        $withKubeconfig = $this->kubeBackup();
        $restic = $this->createMock(ResticStorageBackend::class);
        $restic->method('supports')->willReturn(true);
        $restic->expects($this->once())
            ->method('uploadLocal')
            ->with($withKubeconfig, $this->dumpPath(), ['host' => 'prod-cluster', 'configuration' => 'db dump']);
        $this->buildSource($this->createStub(ProcessRunnerInterface::class), new StorageBackendRegistry([$restic]))->upload($withKubeconfig);

        $direct = $this->kubeBackup();
        $direct->getBackupConfiguration()->setKubeconfig(null);
        $directRestic = $this->createMock(ResticStorageBackend::class);
        $directRestic->method('supports')->willReturn(true);
        $directRestic->expects($this->once())
            ->method('uploadLocal')
            ->with($direct, $this->dumpPath(), ['host' => 'direct', 'configuration' => 'db dump']);
        $this->buildSource($this->createStub(ProcessRunnerInterface::class), new StorageBackendRegistry([$directRestic]))->upload($direct);
    }

    public function testUploadOnNonResticBackendDoesNothing(): void
    {
        $backup = $this->kubeBackup();
        $backend = $this->createStub(StorageBackendInterface::class);
        $backend->method('supports')->willReturn(true);

        $this->buildSource($this->createStub(ProcessRunnerInterface::class), new StorageBackendRegistry([$backend]))->upload($backup);

        $this->assertSame([['info', 'download : Nothing to do']], $this->logsOf($backup));
    }

    public function testCleanupRemovesDumpFileWhenPresent(): void
    {
        $source = $this->buildSource($this->createStub(ProcessRunnerInterface::class));
        $backup = $this->kubeBackup();
        file_put_contents($this->dumpPath(), 'x');

        $source->cleanupLocal($backup);
        $source->cleanupLocal($backup);

        $this->assertFileDoesNotExist($this->dumpPath());
        $this->assertCount(1, $this->logsOf($backup));
    }
}
