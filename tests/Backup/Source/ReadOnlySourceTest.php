<?php

declare(strict_types=1);

namespace App\Tests\Backup\Source;

use App\Backup\Path\TemporaryPathResolver;
use App\Backup\Process\ProcessRunnerInterface;
use App\Backup\Source\ReadOnlySource;
use App\Backup\Storage\StorageBackendRegistry;
use App\Entity\Backup;
use App\Entity\BackupConfiguration;
use App\Tests\Backup\Support\RecordsBackupLogs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReadOnlySourceTest extends TestCase
{
    use RecordsBackupLogs;

    private function buildSource(ProcessRunnerInterface $runner): ReadOnlySource
    {
        return new ReadOnlySource($runner, $this->recordingBackupLogger(), new TemporaryPathResolver(sys_get_temp_dir()), new StorageBackendRegistry([]));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function typeProvider(): iterable
    {
        yield 'read restic' => [BackupConfiguration::TYPE_READ_RESTIC, true];
        yield 'read kopia' => [BackupConfiguration::TYPE_READ_KOPIA, true];
        yield 'restic over ssh' => [BackupConfiguration::TYPE_SSH_RESTIC, false];
        yield 'mysql' => [BackupConfiguration::TYPE_MYSQL, false];
    }

    #[DataProvider('typeProvider')]
    public function testSupportsOnlyReadOnlyTypes(string $type, bool $expected): void
    {
        $source = $this->buildSource($this->createStub(ProcessRunnerInterface::class));

        $this->assertSame($expected, $source->supports(new BackupConfiguration()->setType($type)));
    }

    public function testNeverRunsAProcessAndOnlyLogsNothingToDo(): void
    {
        $runner = $this->createMock(ProcessRunnerInterface::class);
        $runner->expects($this->never())->method('runShell');
        $source = $this->buildSource($runner);
        $backup = new Backup()->setCurrentPlace('download');

        $source->download($backup);
        $backup->setCurrentPlace('upload');
        $source->upload($backup);
        $source->cleanupLocal($backup);

        $this->assertSame([['info', 'download : Nothing to do'], ['info', 'upload : Nothing to do']], $this->logsOf($backup));
    }
}
