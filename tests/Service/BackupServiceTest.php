<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Backup\Workflow\BackupFailure;
use App\Backup\Logging\BackupLogger;
use App\Backup\Process\ProcessExecutionException;
use App\Backup\Process\ProcessOutcome;
use App\Entity\Backup;
use App\Entity\BackupConfiguration;
use App\Repository\BackupRepository;
use App\Service\BackupService;
use App\Tests\Backup\Support\RecordsBackupLogs;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Registry;
use Symfony\Component\Workflow\WorkflowInterface;

final class BackupServiceTest extends TestCase
{
    use RecordsBackupLogs;

    public function testInitBackupShortCircuitsWhenAlreadyBackupedTodayForDailyPeriodicity(): void
    {
        $configuration = new BackupConfiguration()
            ->setName('cfg')
            ->setSlug('cfg')
            ->setPeriodicity(BackupConfiguration::PERIODICITY_DAILY);

        $latest = new Backup()
            ->setBackupConfiguration($configuration)
            ->setCurrentPlace('backuped')
            ->setCreatedAt(new DateTimeImmutable());

        $repository = $this->createMock(BackupRepository::class);
        $repository->method('findOneBy')->willReturn($latest);

        $workflow = $this->createMock(WorkflowInterface::class);
        $workflow->expects($this->never())->method('apply');

        $registry = $this->createMock(Registry::class);
        $registry->method('get')->willReturn($workflow);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('persist');
        $em->expects($this->never())->method('flush');

        new BackupService($em, $registry, $repository, $this->createMock(BackupLogger::class))
            ->initBackup($configuration);
    }

    public function testInitBackupCreatesNewBackupWhenNoneExists(): void
    {
        $configuration = new BackupConfiguration()
            ->setName('cfg')
            ->setSlug('cfg')
            ->setPeriodicity(BackupConfiguration::PERIODICITY_DAILY);

        $repository = $this->createMock(BackupRepository::class);
        $repository->method('findOneBy')->willReturn(null);

        $workflow = $this->createMock(WorkflowInterface::class);
        $workflow->method('can')->willReturnCallback(static fn (Backup $b, string $transition): bool => \in_array($transition, ['start', 'dump'], true));

        $applied = [];
        $workflow->method('apply')->willReturnCallback(static function (Backup $b, string $transition) use (&$applied): Marking {
            $applied[] = $transition;

            return new Marking(['initialized' => 1]);
        });

        $registry = $this->createMock(Registry::class);
        $registry->method('get')->willReturn($workflow);

        $em = $this->createMock(EntityManagerInterface::class);

        new BackupService($em, $registry, $repository, $this->createMock(BackupLogger::class))
            ->initBackup($configuration);

        self::assertSame(['start', 'dump'], $applied);
    }

    public function testInitBackupSilentSkipWhenLatestFailedTodayForDaily(): void
    {
        $configuration = new BackupConfiguration()
            ->setName('cfg')
            ->setSlug('cfg')
            ->setPeriodicity(BackupConfiguration::PERIODICITY_DAILY);

        $latest = new Backup()
            ->setBackupConfiguration($configuration)
            ->setCurrentPlace('failed')
            ->setCreatedAt(new DateTimeImmutable());

        $repository = $this->createMock(BackupRepository::class);
        $repository->method('findOneBy')->willReturn($latest);

        $registry = $this->createMock(Registry::class);
        $registry->expects($this->never())->method('get');

        $logger = $this->createMock(BackupLogger::class);
        $logger->expects($this->never())->method('log');

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('persist');
        $em->expects($this->never())->method('flush');

        new BackupService($em, $registry, $repository, $logger)->initBackup($configuration);
    }

    public function testPerformBackupSilentSkipWhenLatestFailedTodayForDaily(): void
    {
        $configuration = new BackupConfiguration()
            ->setName('cfg')
            ->setSlug('cfg')
            ->setPeriodicity(BackupConfiguration::PERIODICITY_DAILY);

        $latest = new Backup()
            ->setBackupConfiguration($configuration)
            ->setCurrentPlace('failed')
            ->setCreatedAt(new DateTimeImmutable());

        $repository = $this->createMock(BackupRepository::class);
        $repository->method('findOneBy')->willReturn($latest);

        $registry = $this->createMock(Registry::class);
        $registry->expects($this->never())->method('get');

        $logger = $this->createMock(BackupLogger::class);
        $logger->expects($this->never())->method('log');

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('persist');
        $em->expects($this->never())->method('flush');

        new BackupService($em, $registry, $repository, $logger)->performBackup($configuration);
    }

    public function testCompleteBackupSilentSkipWhenLatestFailedTodayForDaily(): void
    {
        $configuration = new BackupConfiguration()
            ->setName('cfg')
            ->setSlug('cfg')
            ->setPeriodicity(BackupConfiguration::PERIODICITY_DAILY);

        $latest = new Backup()
            ->setBackupConfiguration($configuration)
            ->setCurrentPlace('failed')
            ->setCreatedAt(new DateTimeImmutable());

        $repository = $this->createMock(BackupRepository::class);
        $repository->method('findOneBy')->willReturn($latest);

        $registry = $this->createMock(Registry::class);
        $registry->expects($this->never())->method('get');

        $logger = $this->createMock(BackupLogger::class);
        $logger->expects($this->never())->method('log');

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('persist');
        $em->expects($this->never())->method('flush');

        new BackupService($em, $registry, $repository, $logger)->completeBackup($configuration);
    }

    public function testPerformBackupThrowsWhenNoBackupFound(): void
    {
        $configuration = new BackupConfiguration()->setName('missing');

        $repository = $this->createMock(BackupRepository::class);
        $repository->method('findOneBy')->willReturn(null);

        $service = new BackupService(
            $this->createMock(EntityManagerInterface::class),
            $this->createMock(Registry::class),
            $repository,
            $this->createMock(BackupLogger::class),
        );

        $this->expectException(Exception::class);
        $service->performBackup($configuration);
    }

    public function testCompleteBackupAppliesEachTransitionInOrder(): void
    {
        $configuration = new BackupConfiguration()->setName('cfg')->setSlug('cfg');
        $backup = new Backup()
            ->setBackupConfiguration($configuration)
            ->setCreatedAt(new DateTimeImmutable());

        $repository = $this->createMock(BackupRepository::class);
        $repository->method('findOneBy')->willReturn($backup);

        $workflow = $this->createMock(WorkflowInterface::class);
        $workflow->method('can')->willReturn(true);

        $applied = [];
        $workflow->method('apply')->willReturnCallback(static function (Backup $b, string $transition) use (&$applied): Marking {
            $applied[] = $transition;

            return new Marking([$transition => 1]);
        });

        $registry = $this->createMock(Registry::class);
        $registry->method('get')->willReturn($workflow);

        new BackupService(
            $this->createMock(EntityManagerInterface::class),
            $registry,
            $repository,
            $this->createMock(BackupLogger::class),
        )->completeBackup($configuration);

        self::assertSame(['health_check', 'forget', 'backuped'], $applied);
    }

    public function testPerformBackupFailsWorkflowOnException(): void
    {
        $configuration = new BackupConfiguration()->setName('cfg')->setSlug('cfg');
        $backup = new Backup()
            ->setBackupConfiguration($configuration)
            ->setCreatedAt(new DateTimeImmutable());

        $repository = $this->createMock(BackupRepository::class);
        $repository->method('findOneBy')->willReturn($backup);

        $applied = [];
        $workflow = $this->createMock(WorkflowInterface::class);
        $workflow->method('can')->willReturn(true);
        $workflow->method('apply')->willReturnCallback(static function (Backup $b, string $transition) use (&$applied): Marking {
            $applied[] = $transition;
            if ('upload' === $transition) {
                throw new TransitionFailed('upload exploded');
            }

            return new Marking([$transition => 1]);
        });

        $registry = $this->createMock(Registry::class);
        $registry->method('get')->willReturn($workflow);

        new BackupService(
            $this->createMock(EntityManagerInterface::class),
            $registry,
            $repository,
            $this->createMock(BackupLogger::class),
        )->performBackup($configuration);

        self::assertContains('failed', $applied, 'workflow must transition to failed on exception');
    }
    /** @var list<array{Backup, string}> */
    private array $applied = [];

    /** @var list<Backup> */
    private array $persisted = [];

    /** @var list<array<string, mixed>> */
    private array $contexts = [];

    /**
     * A workflow that allows the given transitions and records every applied one, with its backup.
     *
     * @param list<string> $allowed
     */
    private function recordingService(?Backup $latest, array $allowed, ?string $explodingTransition = null, ?BackupLogger $logger = null, ?Exception $explosion = null): BackupService
    {
        $workflow = $this->createMock(WorkflowInterface::class);
        $workflow->method('can')->willReturnCallback(static fn (Backup $backup, string $transition): bool => \in_array($transition, $allowed, true));
        $workflow->method('apply')->willReturnCallback(function (Backup $backup, string $transition, array $context = []) use ($explodingTransition, $explosion): Marking {
            $this->applied[] = [$backup, $transition];
            $this->contexts[] = $context;
            if ($transition === $explodingTransition) {
                throw $explosion ?? new TransitionFailed(\sprintf('%s exploded', $transition));
            }

            return new Marking([$transition => 1]);
        });

        $registry = $this->createMock(Registry::class);
        $registry->method('get')->willReturn($workflow);

        $repository = $this->createMock(BackupRepository::class);
        $repository->method('findOneBy')->willReturn($latest);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('persist')->willReturnCallback(function (object $entity): void {
            \assert($entity instanceof Backup);
            $this->persisted[] = $entity;
        });

        return new BackupService($em, $registry, $repository, $logger ?? $this->createMock(BackupLogger::class));
    }

    private function dailyConfiguration(): BackupConfiguration
    {
        return new BackupConfiguration()->setName('cfg')->setSlug('cfg')->setPeriodicity(BackupConfiguration::PERIODICITY_DAILY);
    }

    /** @return list<string> */
    private function appliedTransitions(): array
    {
        return array_map(static fn (array $entry): string => $entry[1], $this->applied);
    }

    public function testInitBackupStartsAFreshBackupAfterYesterdaysSuccess(): void
    {
        $configuration = $this->dailyConfiguration();
        $yesterday = new Backup()->setBackupConfiguration($configuration)->setCurrentPlace('backuped')->setCreatedAt(new DateTimeImmutable('-1 day'));

        $this->recordingService($yesterday, ['start', 'upload'])->initBackup($configuration);

        $this->assertSame(['start', 'upload'], $this->appliedTransitions());
        $this->assertNotSame($yesterday, $this->applied[0][0]);
        $this->assertSame($configuration, $this->applied[0][0]->getBackupConfiguration());
        $this->assertSame([$this->applied[0][0]], $this->persisted);
    }

    public function testInitBackupResumesTodaysBackupInProgress(): void
    {
        $configuration = $this->dailyConfiguration();
        $today = new Backup()->setBackupConfiguration($configuration)->setCurrentPlace('download')->setCreatedAt(new DateTimeImmutable());

        $this->recordingService($today, ['dump'])->initBackup($configuration);

        $this->assertSame([[$today, 'dump']], $this->applied);
        $this->assertSame([$today], $this->persisted);
    }

    public function testInitBackupFailsYesterdaysUnfinishedBackupAndStartsANewOne(): void
    {
        $configuration = $this->dailyConfiguration();
        $stale = new Backup()->setBackupConfiguration($configuration)->setCurrentPlace('upload')->setCreatedAt(new DateTimeImmutable('-1 day'));

        $this->recordingService($stale, ['start'])->initBackup($configuration);

        $this->assertSame([$stale, 'failed'], $this->applied[0]);
        $this->assertSame('start', $this->applied[1][1]);
        $this->assertNotSame($stale, $this->applied[1][0]);
        $this->assertSame($stale, $this->persisted[0]);
        $this->assertCount(2, $this->persisted);
    }

    public function testInitBackupDoesNotFailAgainAnAlreadyFailedStaleBackup(): void
    {
        $configuration = $this->dailyConfiguration();
        $stale = new Backup()->setBackupConfiguration($configuration)->setCurrentPlace('failed')->setCreatedAt(new DateTimeImmutable('-1 day'));

        $this->recordingService($stale, [])->initBackup($configuration);

        $this->assertSame([], $this->applied);
        $this->assertCount(1, $this->persisted);
        $this->assertNotSame($stale, $this->persisted[0]);
    }

    public function testInitBackupFailsTheWorkflowWhenStartThrows(): void
    {
        $configuration = $this->dailyConfiguration();

        $this->recordingService(null, ['start', 'failed', 'upload'], 'start')->initBackup($configuration);

        $this->assertSame(['start', 'failed'], $this->appliedTransitions());
        $this->assertSame([BackupFailure::STEP_CONTEXT => 'start'], $this->contexts[1]);
        $this->assertCount(1, $this->persisted);
    }

    public function testNonDailyBackupIsNeverTerminalForToday(): void
    {
        $configuration = new BackupConfiguration()->setName('cfg')->setSlug('cfg')->setPeriodicity('weekly');
        $done = new Backup()->setBackupConfiguration($configuration)->setCurrentPlace('backuped')->setCreatedAt(new DateTimeImmutable());

        $this->recordingService($done, ['health_check'])->completeBackup($configuration);

        $this->assertSame([[$done, 'health_check']], $this->applied);
    }

    public function testCompleteBackupFailsTheWorkflowWhenATransitionThrows(): void
    {
        $configuration = $this->dailyConfiguration();
        $backup = new Backup()->setBackupConfiguration($configuration)->setCurrentPlace('cleanup')->setCreatedAt(new DateTimeImmutable());

        $this->recordingService($backup, ['health_check', 'forget'], 'health_check')->completeBackup($configuration);

        $this->assertSame(['health_check'], $this->appliedTransitions());
        $this->assertSame([$backup], $this->persisted);
    }

    public function testPerformBackupFailsTheWorkflowWhenAGuardThrows(): void
    {
        $configuration = $this->dailyConfiguration();
        $backup = new Backup()->setBackupConfiguration($configuration)->setCurrentPlace('dumped')->setCreatedAt(new DateTimeImmutable());

        $workflow = $this->createMock(WorkflowInterface::class);
        $workflow->method('can')->willReturnCallback(static function (Backup $backup, string $transition): bool {
            if ('download' === $transition) {
                throw new RuntimeException('No source supports this backup type');
            }

            return 'failed' === $transition;
        });
        $workflow->method('apply')->willReturnCallback(function (Backup $backup, string $transition, array $context = []): Marking {
            $this->applied[] = [$backup, $transition];
            $this->contexts[] = $context;

            return new Marking([$transition => 1]);
        });

        $registry = $this->createMock(Registry::class);
        $registry->method('get')->willReturn($workflow);
        $repository = $this->createMock(BackupRepository::class);
        $repository->method('findOneBy')->willReturn($backup);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('persist')->willReturnCallback(function (object $entity): void {
            \assert($entity instanceof Backup);
            $this->persisted[] = $entity;
        });

        new BackupService($em, $registry, $repository, $this->createMock(BackupLogger::class))->performBackup($configuration);

        $this->assertSame(['failed'], $this->appliedTransitions());
        $this->assertSame([BackupFailure::STEP_CONTEXT => 'download'], $this->contexts[0]);
        $this->assertSame([$backup], $this->persisted);
    }

    public function testApplyWorkflowAppliesAndPersists(): void
    {
        $backup = new Backup()->setBackupConfiguration($this->dailyConfiguration());

        $this->recordingService(null, [])->applyWorkflow($backup, 'failed');

        $this->assertSame([[$backup, 'failed']], $this->applied);
        $this->assertSame([$backup], $this->persisted);
    }

    public function testStaleBackupIsMarkedFailedWithAWarningNamingItsStep(): void
    {
        $configuration = $this->dailyConfiguration();
        $stale = new Backup()->setBackupConfiguration($configuration)->setCurrentPlace('download')->setCreatedAt(new DateTimeImmutable('-1 day'));

        $this->recordingService($stale, ['start'], logger: $this->recordingBackupLogger())->initBackup($configuration);

        $this->assertSame([
            ['notice', 'Resume backup with current state download'],
            ['warning', 'Backup still at step download from a previous day: marked as failed'],
        ], $this->logsOf($stale));
        $this->assertSame([BackupFailure::STEP_CONTEXT => 'download'], $this->contexts[0]);
    }

    public function testFailedProcessIsReportedWithoutRepeatingItsStderr(): void
    {
        $configuration = $this->dailyConfiguration();
        $backup = new Backup()->setBackupConfiguration($configuration)->setCurrentPlace('download')->setCreatedAt(new DateTimeImmutable());
        $explosion = new ProcessExecutionException(new ProcessOutcome(false, '', "line 1\nline 2", 1, 'rclone sync a b'));

        $this->recordingService($backup, ['upload', 'failed'], 'upload', $this->recordingBackupLogger(), $explosion)->performBackup($configuration);

        $this->assertSame([['error', 'An error occured : Process failed (exit 1): rclone sync a b']], $this->logsOf($backup));
        $this->assertSame(['upload', 'failed'], $this->appliedTransitions());
        $this->assertSame([BackupFailure::STEP_CONTEXT => 'upload'], $this->contexts[1]);
    }

    public function testOtherExceptionIsReportedWithItsMessage(): void
    {
        $configuration = $this->dailyConfiguration();
        $backup = new Backup()->setBackupConfiguration($configuration)->setCurrentPlace('download')->setCreatedAt(new DateTimeImmutable());

        $this->recordingService($backup, ['upload', 'failed'], 'upload', $this->recordingBackupLogger())->performBackup($configuration);

        $this->assertSame([['error', 'An error occured : upload exploded']], $this->logsOf($backup));
    }
}

/**
 * Thrown by the fake workflow when a transition is set to fail.
 */
final class TransitionFailed extends RuntimeException
{
}
