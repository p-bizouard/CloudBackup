<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Backup\Process\ProcessRunnerInterface;
use App\Command\BackupStartCommand;
use App\Entity\Backup;
use App\Entity\Log;
use App\Repository\BackupConfigurationRepository;
use App\Service\BackupService;
use App\Tests\Backup\Support\ScriptedProcessRunner;
use App\Tests\Fixtures\Factory\BackupConfigurationFactory;
use App\Tests\Fixtures\Factory\StorageFactory;
use App\Tests\KernelTestCase;
use DateTimeImmutable;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

final class BackupStartCommandTest extends KernelTestCase
{
    private LockFactory $lockFactory;

    protected function setUp(): void
    {
        parent::setUp();
        // The application locks through Redis; an in-memory store keeps the test self-contained.
        $this->lockFactory = new LockFactory(new InMemoryStore());
    }

    private function tester(?BackupConfigurationRepository $repository = null): CommandTester
    {
        $container = self::getContainer();

        return new CommandTester(new BackupStartCommand(
            $repository ?? $container->get(BackupConfigurationRepository::class),
            $this->em(),
            $container->get(BackupService::class),
            $this->lockFactory,
        )->setName('app:backup:start'));
    }

    public function testRunsEveryEnabledConfigurationThroughTheWholeWorkflow(): void
    {
        $snapshots = (string) json_encode([['time' => new DateTimeImmutable('-1 hour')->format('Y-m-d\TH:i:s').'.5Z']]);
        $runner = new ScriptedProcessRunner()
            ->on('(restic snapshots', output: 'repository ready')
            ->on('restic check', output: 'no errors were found')
            ->on('restic snapshots', output: $snapshots)
            ->on('restic stats', output: '{"total_size":2048}');
        self::getContainer()->set(ProcessRunnerInterface::class, $runner);
        $configuration = BackupConfigurationFactory::new()->readRestic()->create([
            'storage' => StorageFactory::new()->restic()->create(['resticRepo' => 's3:https://s3.example.test/bucket', 'resticPassword' => 'pw']),
        ])->_real();
        BackupConfigurationFactory::new()->readRestic()->create(['enabled' => false]);

        $tester = $this->tester();
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        $backups = $this->em()->getRepository(Backup::class)->findAll();
        $this->assertCount(1, $backups);
        $this->assertSame($configuration->getId(), $backups[0]->getBackupConfiguration()->getId());
        $this->assertSame('backuped', $backups[0]->getCurrentPlace());
        $this->assertSame(2048, $backups[0]->getResticSize());
        $this->assertSame('(restic snapshots > /dev/null 2>&1) || restic init', $runner->commands()[0]);
    }

    public function testFailsWhenAnotherRunHoldsTheLock(): void
    {
        $held = $this->lockFactory->createLock('app:backup:start');
        $this->assertTrue($held->acquire());

        $tester = $this->tester();
        $exitCode = $tester->execute([]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('Cannot acquire lock', $tester->getDisplay());
    }

    public function testLogsAGeneralErrorAndReleasesTheLock(): void
    {
        $repository = $this->createMock(BackupConfigurationRepository::class);
        $repository->method('findBy')->willThrowException(new RuntimeException('database unavailable'));

        $tester = $this->tester($repository);
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        $this->assertStringContainsString('General error : database unavailable', $tester->getDisplay());
        $logs = $this->em()->getRepository(Log::class)->findBy(['message' => 'General error : database unavailable']);
        $this->assertCount(1, $logs);
        $this->assertSame(Log::LOG_ERROR, $logs[0]->getLevel());
        $this->assertTrue($this->lockFactory->createLock('app:backup:start')->acquire());
    }
}
