<?php

declare(strict_types=1);

namespace App\Tests\Backup\Source;

use App\Backup\Logging\BackupLogger;
use App\Backup\Path\TemporaryPathResolver;
use App\Backup\Process\ProcessExecutionException;
use App\Backup\Process\ProcessOutcome;
use App\Backup\Process\ProcessRunnerInterface;
use App\Backup\Source\AbstractBackupSource;
use App\Backup\Storage\StorageBackendRegistry;
use App\Entity\Backup;
use App\Entity\BackupConfiguration;
use App\Entity\Log;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class AbstractBackupSourceTest extends TestCase
{
    private function buildSource(): FakeBackupSource
    {
        return new FakeBackupSource(
            $this->createStub(ProcessRunnerInterface::class),
            new BackupLogger(new NullLogger(), $this->createStub(EntityManagerInterface::class)),
            new TemporaryPathResolver(sys_get_temp_dir()),
            new StorageBackendRegistry([]),
        );
    }

    /**
     * @return list<array{?string, ?string}>
     */
    private function logsOf(Backup $backup): array
    {
        return array_map(
            static fn (Log $log): array => [$log->getLevel(), $log->getMessage()],
            array_values($backup->getLogs()->toArray()),
        );
    }

    public function testDefaultHooksAreNoOps(): void
    {
        $source = $this->buildSource();
        $backup = new Backup();

        $this->assertTrue($source->isDownloadComplete($backup));
        $this->assertTrue($source->isLocallyCleaned($backup));
        $this->assertNull($source->getSnapshotStatus($backup));
        $this->assertSame([], $this->logsOf($backup));
    }

    public function testOnDumpLogsNothingToDoWithCurrentPlace(): void
    {
        $backup = new Backup()->setCurrentPlace('dump');

        $this->buildSource()->onDump($backup);

        $this->assertSame([['info', 'dump : Nothing to do']], $this->logsOf($backup));
    }

    public function testFailOrLogLogsOutputOnSuccess(): void
    {
        $backup = new Backup();

        $this->buildSource()->exposeFailOrLog($backup, new ProcessOutcome(true, 'snapshot 1a2b saved', '', 0, 'restic backup'), 'restic backup');

        $this->assertSame([['info', 'snapshot 1a2b saved']], $this->logsOf($backup));
    }

    public function testFailOrLogLogsErrorAndThrowsOnFailure(): void
    {
        $backup = new Backup();
        $outcome = new ProcessOutcome(false, '', 'repository locked', 1, 'restic backup');

        try {
            $this->buildSource()->exposeFailOrLog($backup, $outcome, 'restic backup');
            $this->fail('ProcessExecutionException was not thrown');
        } catch (ProcessExecutionException $exception) {
            $this->assertSame($outcome, $exception->outcome);
        }

        $this->assertSame([['error', 'Error executing restic backup - repository locked']], $this->logsOf($backup));
    }
}

final class FakeBackupSource extends AbstractBackupSource
{
    public function supports(BackupConfiguration $backupConfiguration): bool
    {
        return true;
    }

    public function download(Backup $backup): void
    {
    }

    public function cleanupLocal(Backup $backup): void
    {
    }

    public function upload(Backup $backup): void
    {
    }

    public function exposeFailOrLog(Backup $backup, ProcessOutcome $outcome, string $context): void
    {
        $this->failOrLog($backup, $outcome, $context);
    }
}
