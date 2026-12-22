<?php

declare(strict_types=1);

namespace App\Tests\Backup\Source;

use DateTimeImmutable;
use App\Backup\Logging\BackupLogger;
use App\Backup\Process\ProcessExecutionException;
use App\Backup\Path\TemporaryPathResolver;
use App\Backup\Process\ProcessOutcome;
use App\Backup\Process\ProcessRunnerInterface;
use App\Backup\Source\OsInstanceSource;
use App\Backup\Storage\ResticStorageBackend;
use App\Backup\Storage\StorageBackendInterface;
use App\Backup\Storage\StorageBackendRegistry;
use App\Entity\Backup;
use App\Entity\BackupConfiguration;
use App\Entity\OSInstance;
use App\Entity\OSProject;
use App\Entity\Storage;
use App\Tests\Backup\Support\BuildsSshBackups;
use App\Tests\Backup\Support\RecordsBackupLogs;
use App\Tests\Backup\Support\ScriptedProcessRunner;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class OsInstanceSourceTest extends TestCase
{
    use BuildsSshBackups;
    use RecordsBackupLogs;

    private const string IMAGE = '[{"ID":"img-1","Checksum":"abc","Size":42,"Status":"active"}]';

    public function testSupportsOnlyOsInstance(): void
    {
        $source = $this->buildSource($this->createMock(ProcessRunnerInterface::class));

        self::assertTrue($source->supports(new BackupConfiguration()->setType(BackupConfiguration::TYPE_OS_INSTANCE)));
        self::assertFalse($source->supports(new BackupConfiguration()->setType(BackupConfiguration::TYPE_MYSQL)));
    }

    public function testGetSnapshotStatusReturnsNullWhenImageMissing(): void
    {
        $runner = $this->createMock(ProcessRunnerInterface::class);
        $runner->method('runShell')->willReturn(new ProcessOutcome(true, '[]', '', 0, 'openstack image list'));

        $source = $this->buildSource($runner);
        $backup = $this->buildBackup();

        self::assertNull($source->getSnapshotStatus($backup));
    }

    public function testGetSnapshotStatusPersistsAttributesWhenImageFound(): void
    {
        $runner = $this->createMock(ProcessRunnerInterface::class);
        $runner->method('runShell')->willReturn(new ProcessOutcome(
            true,
            json_encode([['ID' => 'img-1', 'Checksum' => 'abc', 'Size' => 42, 'Status' => 'active']]),
            '',
            0,
            'openstack image list',
        ));

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('persist');
        $em->expects($this->once())->method('flush');

        $source = $this->buildSource($runner, $em);
        $backup = $this->buildBackup();

        self::assertSame('active', $source->getSnapshotStatus($backup));
        self::assertSame('img-1', $backup->getOsImageId());
        self::assertSame('abc', $backup->getChecksum());
        self::assertSame(42, $backup->getSize());
    }

    private function scriptedSource(ScriptedProcessRunner $runner, ?EntityManagerInterface $entityManager = null, ?StorageBackendRegistry $registry = null): OsInstanceSource
    {
        return new OsInstanceSource(
            $runner,
            $this->recordingBackupLogger(),
            new TemporaryPathResolver($this->workDir()),
            $registry ?? new StorageBackendRegistry([]),
            $entityManager ?? $this->createStub(EntityManagerInterface::class),
        );
    }

    private function imagePath(): string
    {
        return $this->workDir().'/cfg.qcow2';
    }

    public function testOnDumpSkipsSnapshotWhenImageAlreadyExists(): void
    {
        $runner = new ScriptedProcessRunner()->on('openstack image list', output: self::IMAGE);
        $backup = $this->buildBackup();

        $this->scriptedSource($runner)->onDump($backup);

        $this->assertCount(1, $runner->calls);
        $this->assertContains(['notice', 'Snapshot already found with active'], $this->logsOf($backup));
    }

    public function testOnDumpCreatesServerImageWithOpenStackEnv(): void
    {
        $runner = new ScriptedProcessRunner()->on('openstack image list', output: '[]')->on('openstack server image create', output: 'created');
        $backup = $this->buildBackup();
        $backup->getBackupConfiguration()->getOsInstance()->setOSRegionName('RegionOne');

        $this->scriptedSource($runner)->onDump($backup);

        $create = $runner->calls[1];
        $this->assertSame('cfg-2026-05-16', $create['env']['BACKUP_NAME']);
        $this->assertSame('os-id', $create['env']['OS_INSTANCE_ID']);
        $this->assertSame('RegionOne', $create['env']['OS_REGION_NAME']);
        $this->assertSame(OsInstanceSource::SNAPSHOT_TIMEOUT, $create['timeout']);
    }

    public function testOnDumpFailureThrows(): void
    {
        $runner = new ScriptedProcessRunner()->on('openstack image list', output: '[]')->on('openstack server image create', successful: false, errorOutput: 'quota exceeded');

        $this->expectException(ProcessExecutionException::class);

        $this->scriptedSource($runner)->onDump($this->buildBackup());
    }

    public function testSnapshotLookupFailuresThrow(): void
    {
        foreach ([[false, ''], [true, 'null']] as [$successful, $output]) {
            $runner = new ScriptedProcessRunner()->on('openstack image list', successful: $successful, output: $output, errorOutput: 'auth failed');
            try {
                $this->scriptedSource($runner)->getSnapshotStatus($this->buildBackup());
                $this->fail('ProcessExecutionException was not thrown');
            } catch (ProcessExecutionException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testSnapshotStatusDoesNotPersistKnownImage(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('flush');
        $backup = $this->buildBackup()->setOsImageId('img-1')->setSize(42);

        $status = $this->scriptedSource(new ScriptedProcessRunner()->on('openstack image list', output: self::IMAGE), $entityManager)->getSnapshotStatus($backup);

        $this->assertSame('active', $status);
    }

    public function testDownloadWithoutImageYetDoesNothing(): void
    {
        $runner = new ScriptedProcessRunner()->on('openstack image list', output: '[]');
        $backup = $this->buildBackup();

        $this->scriptedSource($runner)->download($backup);

        $this->assertCount(1, $runner->calls);
        $this->assertNull($backup->getOsImageId());
    }

    public function testDownloadListFailuresThrow(): void
    {
        foreach ([[false, ''], [true, 'null']] as [$successful, $output]) {
            $runner = new ScriptedProcessRunner()->on('openstack image list', successful: $successful, output: $output);
            try {
                $this->scriptedSource($runner)->download($this->buildBackup());
                $this->fail('ProcessExecutionException was not thrown');
            } catch (ProcessExecutionException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testDownloadRecordsImageThenSavesIt(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');
        $runner = new ScriptedProcessRunner()->on('openstack image list', output: self::IMAGE)->on('openstack image save', output: 'saved');
        $backup = $this->buildBackup();

        $this->scriptedSource($runner, $entityManager)->download($backup);

        $this->assertSame('img-1', $backup->getOsImageId());
        $this->assertSame('abc', $backup->getChecksum());
        $this->assertSame(42, $backup->getSize());
        $this->assertSame($this->imagePath(), $runner->calls[1]['env']['IMAGE_DESTINATION']);
        $this->assertSame('img-1', $runner->calls[1]['env']['IMAGE_ID']);
        $this->assertSame(OsInstanceSource::DOWNLOAD_TIMEOUT, $runner->calls[1]['timeout']);
        $this->assertContains(['notice', 'Openstack image downloaded'], $this->logsOf($backup));
    }

    public function testDownloadSkipsAlreadyDownloadedImage(): void
    {
        file_put_contents($this->imagePath(), str_repeat('x', 42));
        $runner = new ScriptedProcessRunner();
        $backup = $this->buildBackup()->setOsImageId('img-1')->setSize(42);

        $this->scriptedSource($runner)->download($backup);

        $this->assertSame([], $runner->calls);
        $this->assertContains(['notice', 'Openstack image already downloaded'], $this->logsOf($backup));
    }

    public function testDownloadSaveFailureDeletesImageAndPartialFile(): void
    {
        file_put_contents($this->imagePath(), 'partial');
        $runner = new ScriptedProcessRunner()
            ->on('openstack image save', successful: false, errorOutput: 'connection reset')
            ->on('openstack image list', output: self::IMAGE)
            ->on('openstack image delete');
        $backup = $this->buildBackup()->setOsImageId('img-1')->setSize(42);

        try {
            $this->scriptedSource($runner)->download($backup);
            $this->fail('ProcessExecutionException was not thrown');
        } catch (ProcessExecutionException) {
            // Expected: the assertions below check what the failure left behind.
        }

        $this->assertStringStartsWith('openstack image delete', $runner->commands()[2]);
        $this->assertSame('img-1', $runner->calls[2]['env']['OS_IMAGE_ID']);
        $this->assertFileDoesNotExist($this->imagePath());
    }

    public function testIsDownloadCompleteNeedsSizeAndMatchingFile(): void
    {
        $source = $this->scriptedSource(new ScriptedProcessRunner());
        $backup = $this->buildBackup();

        $this->assertFalse($source->isDownloadComplete($backup));

        $backup->setSize(42);
        file_put_contents($this->imagePath(), 'short');
        $this->assertFalse($source->isDownloadComplete($backup));

        file_put_contents($this->imagePath(), str_repeat('x', 42));
        $this->assertTrue($source->isDownloadComplete($backup));

        $warnings = array_values(array_filter($this->logsOf($backup), static fn (array $log): bool => 'warning' === $log[0]));
        $this->assertSame(['warning', 'Openstack image not backuped'], $warnings[0]);
        $this->assertStringStartsWith('Openstack image not downloaded : ', (string) $warnings[1][1]);
        $this->assertCount(2, $warnings);
    }

    public function testUploadTagsProjectInstanceAndConfiguration(): void
    {
        $backup = $this->buildBackup();
        $restic = $this->createMock(ResticStorageBackend::class);
        $restic->method('supports')->willReturn(true);
        $restic->expects($this->once())
            ->method('uploadLocal')
            ->with($backup, $this->imagePath(), ['project' => 'proj', 'instance' => 'inst', 'configuration' => 'cfg']);

        $this->scriptedSource(new ScriptedProcessRunner(), registry: new StorageBackendRegistry([$restic]))->upload($backup);
    }

    public function testUploadOnNonResticBackendDoesNothing(): void
    {
        $backup = $this->buildBackup()->setCurrentPlace('upload');
        $backend = $this->createStub(StorageBackendInterface::class);
        $backend->method('supports')->willReturn(true);

        $this->scriptedSource(new ScriptedProcessRunner(), registry: new StorageBackendRegistry([$backend]))->upload($backup);

        $this->assertSame([['info', 'upload : Nothing to do']], $this->logsOf($backup));
    }

    public function testCleanupRemovesFileAndDeletesExistingImage(): void
    {
        file_put_contents($this->imagePath(), 'image');
        $runner = new ScriptedProcessRunner()->on('openstack image list', output: self::IMAGE)->on('openstack image delete', output: 'deleted');
        $backup = $this->buildBackup()->setOsImageId('img-1');

        $this->scriptedSource($runner)->cleanupLocal($backup);

        $this->assertFileDoesNotExist($this->imagePath());
        $this->assertStringStartsWith('openstack image delete', $runner->commands()[1]);
    }

    public function testCleanupWithoutImageOnlyLooksItUp(): void
    {
        $runner = new ScriptedProcessRunner()->on('openstack image list', output: '[]');

        $this->scriptedSource($runner)->cleanupLocal($this->buildBackup());

        $this->assertCount(1, $runner->calls);
    }

    public function testIsLocallyCleanedChecksImageThenFile(): void
    {
        $backup = $this->buildBackup();

        $this->assertFalse($this->scriptedSource(new ScriptedProcessRunner()->on('openstack image list', output: self::IMAGE))->isLocallyCleaned($backup));

        file_put_contents($this->imagePath(), 'image');
        $this->assertFalse($this->scriptedSource(new ScriptedProcessRunner()->on('openstack image list', output: '[]'))->isLocallyCleaned($backup));

        unlink($this->imagePath());
        $this->assertTrue($this->scriptedSource(new ScriptedProcessRunner()->on('openstack image list', output: '[]'))->isLocallyCleaned($backup));
    }

    private function buildSource(
        ProcessRunnerInterface $runner,
        ?EntityManagerInterface $entityManager = null,
    ): OsInstanceSource {
        return new OsInstanceSource(
            $runner,
            $this->createMock(BackupLogger::class),
            new TemporaryPathResolver(sys_get_temp_dir()),
            $this->createMock(StorageBackendRegistry::class),
            $entityManager ?? $this->createMock(EntityManagerInterface::class),
        );
    }

    private function buildBackup(): Backup
    {
        $project = new OSProject()
            ->setName('proj')
            ->setSlug('proj');
        $instance = new OSInstance()
            ->setName('inst')
            ->setSlug('inst')
            ->setId('os-id')
            ->setOSProject($project);

        $configuration = new BackupConfiguration()
            ->setName('cfg')
            ->setSlug('cfg')
            ->setType(BackupConfiguration::TYPE_OS_INSTANCE)
            ->setStorage(new Storage()->setType(Storage::TYPE_RESTIC))
            ->setOsInstance($instance);

        return new Backup()
            ->setBackupConfiguration($configuration)
            ->setCreatedAt(new DateTimeImmutable('2026-05-16'));
    }
}
