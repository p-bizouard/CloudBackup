<?php

declare(strict_types=1);

namespace App\Tests\EventSubscriber;

use App\Backup\Workflow\BackupFailure;
use App\Backup\Logging\BackupLogger;
use App\Backup\Process\ProcessExecutionException;
use App\Backup\Process\ProcessOutcome;
use App\Backup\Source\BackupSourceInterface;
use App\Backup\Source\BackupSourceRegistry;
use App\Backup\Storage\ResticStorageBackend;
use App\Backup\Storage\StorageBackendInterface;
use App\Backup\Storage\StorageBackendRegistry;
use App\Entity\Backup;
use App\Entity\BackupConfiguration;
use App\Entity\Storage;
use App\EventSubscriber\BackupSubscriber;
use App\Repository\BackupRepository;
use App\Service\MailerService;
use App\Tests\Backup\Support\RecordsBackupLogs;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Workflow\Event\EnterEvent;
use Symfony\Component\Workflow\Event\Event;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\WorkflowInterface;

final class BackupSubscriberTest extends TestCase
{
    use RecordsBackupLogs;

    public function testOnStartInitialisesResticRepository(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_MYSQL);
        $event = $this->buildEvent($backup);

        $resticBackend = $this->createMock(ResticStorageBackend::class);
        $resticBackend->expects($this->once())->method('initRepository')->with($backup);

        $storageRegistry = $this->createMock(StorageBackendRegistry::class);
        $storageRegistry->method('forStorage')->willReturn($resticBackend);

        $this->buildSubscriber(storageRegistry: $storageRegistry)->onStart($event);
    }

    public function testOnStartIsNoopForRcloneStorage(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RCLONE, BackupConfiguration::TYPE_RCLONE);

        $storageRegistry = $this->createMock(StorageBackendRegistry::class);
        $storageRegistry->expects($this->never())->method('forStorage');

        $this->buildSubscriber(storageRegistry: $storageRegistry)->onStart($this->buildEvent($backup));
    }

    public function testOnDownloadDelegatesToSource(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_MYSQL);

        $source = $this->createMock(BackupSourceInterface::class);
        $source->expects($this->once())->method('download')->with($backup);

        $sourceRegistry = $this->createMock(BackupSourceRegistry::class);
        $sourceRegistry->method('forConfiguration')->willReturn($source);

        $this->buildSubscriber(sourceRegistry: $sourceRegistry)->onDownload($this->buildEvent($backup));
    }

    public function testOnUploadDelegatesToSource(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_MYSQL);

        $source = $this->createMock(BackupSourceInterface::class);
        $source->expects($this->once())->method('upload')->with($backup);

        $sourceRegistry = $this->createMock(BackupSourceRegistry::class);
        $sourceRegistry->method('forConfiguration')->willReturn($source);

        $this->buildSubscriber(sourceRegistry: $sourceRegistry)->onUpload($this->buildEvent($backup));
    }

    public function testOnHealthCheckDelegatesToStorageBackend(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_MYSQL);

        $backend = $this->createMock(StorageBackendInterface::class);
        $backend->expects($this->once())->method('healthCheck')->with($backup, true);

        $registry = $this->createMock(StorageBackendRegistry::class);
        $registry->method('forStorage')->willReturn($backend);

        $this->buildSubscriber(storageRegistry: $registry)->onHealthCheck($this->buildEvent($backup));
    }

    public function testOnForgetSkipsResticPruneForReadResticType(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_READ_RESTIC);

        $registry = $this->createMock(StorageBackendRegistry::class);
        $registry->expects($this->never())->method('forStorage');

        $this->buildSubscriber(storageRegistry: $registry)->onForget($this->buildEvent($backup));
    }

    public function testOnForgetRunsResticPruneForResticStorage(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_MYSQL);

        $backend = $this->createMock(StorageBackendInterface::class);
        $backend->expects($this->once())->method('prune')->with($backup);

        $registry = $this->createMock(StorageBackendRegistry::class);
        $registry->method('forStorage')->willReturn($backend);

        $this->buildSubscriber(storageRegistry: $registry)->onForget($this->buildEvent($backup));
    }

    public function testOnFailedSendsEmailWhenThresholdReached(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_MYSQL);
        $backup->getBackupConfiguration()->setNotifyEvery(3);

        $repo = $this->createMock(BackupRepository::class);
        $repo->method('countFailedBackupsSinceLastSuccess')->willReturn(2);

        $failedStep = 'upload';
        $consecutiveFailures = 3;
        $mailer = $this->createMock(MailerService::class);
        $mailer->expects($this->once())->method('sendFailedBackupReport')->with($backup, $failedStep, $consecutiveFailures);

        $this->buildSubscriber(mailer: $mailer, repository: $repo)
            ->onFailed($this->buildFailedEvent($backup, [BackupFailure::STEP_CONTEXT => $failedStep]));
    }

    public function testOnFailedReportsNoStepWhenTheFailureCarriesNone(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_MYSQL);
        $backup->getBackupConfiguration()->setNotifyEvery(1);

        $mailer = $this->createMock(MailerService::class);
        $mailer->expects($this->once())->method('sendFailedBackupReport')->with($backup, null, 1);

        $this->buildSubscriber(mailer: $mailer, repository: $this->createStub(BackupRepository::class))
            ->onFailed($this->buildFailedEvent($backup));
    }

    public function testOnFailedSilentWhenNotifyEveryIsZero(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_MYSQL);
        $backup->getBackupConfiguration()->setNotifyEvery(0);

        $mailer = $this->createMock(MailerService::class);
        $mailer->expects($this->never())->method('sendFailedBackupReport');

        $this->buildSubscriber(mailer: $mailer)->onFailed($this->buildFailedEvent($backup));
    }

    public function testGuardStartBlocksWhenBeforeAllowedHour(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_MYSQL);
        $backup->getBackupConfiguration()->setNotBefore(99);

        $guard = $this->buildGuardEvent($backup);

        $this->buildSubscriber()->guardStart($guard);

        self::assertTrue($guard->isBlocked());
    }

    public function testGuardStartAllowsWhenHourPermits(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_MYSQL);
        $backup->getBackupConfiguration()->setNotBefore(0);

        $guard = $this->buildGuardEvent($backup);

        $this->buildSubscriber()->guardStart($guard);

        self::assertFalse($guard->isBlocked());
    }

    public function testGuardDownloadBlocksWhenSnapshotNotFoundForOsInstance(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_OS_INSTANCE);

        $source = $this->createMock(BackupSourceInterface::class);
        $source->method('getSnapshotStatus')->willReturn(null);

        $registry = $this->createMock(BackupSourceRegistry::class);
        $registry->method('forConfiguration')->willReturn($source);

        $guard = $this->buildGuardEvent($backup);
        $this->buildSubscriber(sourceRegistry: $registry)->guardDownload($guard);

        self::assertTrue($guard->isBlocked());
    }

    public function testGuardDownloadAllowsForNonOsInstance(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_MYSQL);

        $source = $this->createMock(BackupSourceInterface::class);
        $source->expects($this->never())->method('getSnapshotStatus');

        $registry = $this->createMock(BackupSourceRegistry::class);
        $registry->method('forConfiguration')->willReturn($source);

        $guard = $this->buildGuardEvent($backup);
        $this->buildSubscriber(sourceRegistry: $registry)->guardDownload($guard);

        self::assertFalse($guard->isBlocked());
    }

    public function testGuardDownloadBlocksOnSourceException(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_OS_INSTANCE);

        $source = $this->createMock(BackupSourceInterface::class);
        $source->method('getSnapshotStatus')->willThrowException(new Exception('openstack down'));

        $registry = $this->createMock(BackupSourceRegistry::class);
        $registry->method('forConfiguration')->willReturn($source);

        $guard = $this->buildGuardEvent($backup);
        $this->buildSubscriber(sourceRegistry: $registry)->guardDownload($guard);

        self::assertTrue($guard->isBlocked());
    }

    public function testGuardUploadBlocksWhenDownloadIncomplete(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_MYSQL);

        $source = $this->createMock(BackupSourceInterface::class);
        $source->method('isDownloadComplete')->willReturn(false);

        $registry = $this->createMock(BackupSourceRegistry::class);
        $registry->method('forConfiguration')->willReturn($source);

        $guard = $this->buildGuardEvent($backup);
        $this->buildSubscriber(sourceRegistry: $registry)->guardUpload($guard);

        self::assertTrue($guard->isBlocked());
    }

    public function testGuardHealthCheckRetriesCleanupWhenNotCleaned(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_MYSQL);

        $source = $this->createMock(BackupSourceInterface::class);
        $source->method('isLocallyCleaned')->willReturn(false);
        $source->expects($this->once())->method('cleanupLocal')->with($backup);

        $registry = $this->createMock(BackupSourceRegistry::class);
        $registry->method('forConfiguration')->willReturn($source);

        $guard = $this->buildGuardEvent($backup);
        $this->buildSubscriber(sourceRegistry: $registry)->guardHealthCheck($guard);

        self::assertTrue($guard->isBlocked());
    }

    public function testGuardForgetRetriesHealthCheckWhenResticSizeMissing(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_MYSQL);
        $backup->setResticSize(null);

        $backend = $this->createMock(StorageBackendInterface::class);
        $backend->expects($this->once())->method('healthCheck')->with($backup, true);

        $registry = $this->createMock(StorageBackendRegistry::class);
        $registry->method('forStorage')->willReturn($backend);

        $guard = $this->buildGuardEvent($backup);
        $this->buildSubscriber(storageRegistry: $registry)->guardForget($guard);

        self::assertTrue($guard->isBlocked());
    }

    private function sourceRegistryWith(BackupSourceInterface $source): BackupSourceRegistry
    {
        return new BackupSourceRegistry([$source]);
    }

    private function sourceStub(): BackupSourceInterface&MockObject
    {
        $source = $this->createMock(BackupSourceInterface::class);
        $source->method('supports')->willReturn(true);

        return $source;
    }

    private function storageRegistryWith(StorageBackendInterface&MockObject $backend): StorageBackendRegistry
    {
        $backend->method('supports')->willReturn(true);

        return new StorageBackendRegistry([$backend]);
    }

    public function testOnStartLogsNothingToDoForKopiaStorage(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_KOPIA, BackupConfiguration::TYPE_READ_KOPIA);

        $this->buildSubscriber(logger: $this->recordingBackupLogger())->onStart($this->buildEvent($backup));

        $this->assertSame([['info', 'initialized : Nothing to do']], $this->logsOf($backup));
    }

    public function testOnDumpAndOnCleanupDelegateToSource(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_OS_INSTANCE);
        $source = $this->sourceStub();
        $source->expects($this->once())->method('onDump')->with($backup);
        $source->expects($this->once())->method('cleanupLocal')->with($backup);
        $subscriber = $this->buildSubscriber(sourceRegistry: $this->sourceRegistryWith($source));

        $subscriber->onDump($this->buildEvent($backup));
        $subscriber->onCleanup($this->buildEvent($backup));
    }

    public function testOnForgetPrunesRcloneStorage(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RCLONE, BackupConfiguration::TYPE_RCLONE);
        $backend = $this->createMock(StorageBackendInterface::class);
        $backend->expects($this->once())->method('prune')->with($backup);

        $this->buildSubscriber(storageRegistry: $this->storageRegistryWith($backend))->onForget($this->buildEvent($backup));
    }

    public function testOnForgetDoesNothingForKopiaStorage(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_KOPIA, BackupConfiguration::TYPE_READ_KOPIA);
        $backend = $this->createMock(StorageBackendInterface::class);
        $backend->expects($this->never())->method('prune');

        $this->buildSubscriber(storageRegistry: $this->storageRegistryWith($backend))->onForget($this->buildEvent($backup));
    }

    public function testOnEnterAllAndOnGuardAllTraceTheTransitionWithoutStoringIt(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_MYSQL);
        $traced = [];
        $psr = $this->createMock(LoggerInterface::class);
        $psr->expects($this->exactly(2))->method('debug')->willReturnCallback(static function (string $message) use (&$traced): void {
            $traced[] = $message;
        });
        $subscriber = $this->buildSubscriber(logger: new BackupLogger($psr, $this->createStub(EntityManagerInterface::class)));

        $subscriber->onEnterAll($this->buildEvent($backup));
        $subscriber->onGuardAll($this->buildGuardEvent($backup));

        $this->assertSame(['Transition cfg from initialized to upload', 'GuardAll from initialized to start'], $traced);
        $this->assertSame([], $this->logsOf($backup));
    }

    public function testGuardDownloadBlocksUntilSnapshotIsActive(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_OS_INSTANCE);
        $source = $this->sourceStub();
        $source->method('getSnapshotStatus')->willReturnOnConsecutiveCalls('queued', 'active');
        $subscriber = $this->buildSubscriber(sourceRegistry: $this->sourceRegistryWith($source), logger: $this->recordingBackupLogger());

        $pending = $this->buildGuardEvent($backup);
        $subscriber->guardDownload($pending);
        $ready = $this->buildGuardEvent($backup);
        $subscriber->guardDownload($ready);

        $this->assertTrue($pending->isBlocked());
        $this->assertSame('Snapshot not ready : queued', iterator_to_array($pending->getTransitionBlockerList())[0]->getMessage());
        $this->assertFalse($ready->isBlocked());
    }

    public function testGuardUploadBlocksOnSourceErrorAndAllowsCompleteDownload(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_MYSQL);
        $source = $this->sourceStub();
        $source->method('isDownloadComplete')->willReturnOnConsecutiveCalls(true, $this->throwException(new RuntimeException('disk error')));
        $subscriber = $this->buildSubscriber(sourceRegistry: $this->sourceRegistryWith($source), logger: $this->recordingBackupLogger());

        $complete = $this->buildGuardEvent($backup);
        $subscriber->guardUpload($complete);
        $failing = $this->buildGuardEvent($backup);
        $subscriber->guardUpload($failing);

        $this->assertFalse($complete->isBlocked());
        $this->assertTrue($failing->isBlocked());
        $this->assertContains(['error', 'Guard upload error : disk error'], $this->logsOf($backup));
    }

    public function testGuardUploadLogsAProcessFailureWithoutTheStderrTheSourceAlreadyLogged(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_MYSQL);
        $source = $this->sourceStub();
        $source->method('isDownloadComplete')->willThrowException(new ProcessExecutionException(new ProcessOutcome(false, '', 'disk full', 2, 'mysqldump')));
        $subscriber = $this->buildSubscriber(sourceRegistry: $this->sourceRegistryWith($source), logger: $this->recordingBackupLogger());

        $subscriber->guardUpload($this->buildGuardEvent($backup));

        $this->assertContains(['error', 'Guard upload error : Process failed (exit 2): mysqldump'], $this->logsOf($backup));
    }

    public function testGuardCleanupNeverBlocks(): void
    {
        $event = $this->buildGuardEvent($this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_MYSQL));

        $this->buildSubscriber()->guardCleanup($event);

        $this->assertFalse($event->isBlocked());
    }

    public function testGuardHealthCheckAllowsCleanedBackup(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_MYSQL);
        $source = $this->sourceStub();
        $source->method('isLocallyCleaned')->willReturn(true);
        $source->expects($this->never())->method('cleanupLocal');
        $event = $this->buildGuardEvent($backup);

        $this->buildSubscriber(sourceRegistry: $this->sourceRegistryWith($source))->guardHealthCheck($event);

        $this->assertFalse($event->isBlocked());
    }

    public function testGuardHealthCheckBlocksWhenCleanCheckFails(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_OS_INSTANCE);
        $source = $this->sourceStub();
        $source->method('isLocallyCleaned')->willThrowException(new RuntimeException('openstack unreachable'));
        $event = $this->buildGuardEvent($backup);

        $this->buildSubscriber(sourceRegistry: $this->sourceRegistryWith($source), logger: $this->recordingBackupLogger())->guardHealthCheck($event);

        $this->assertTrue($event->isBlocked());
        $this->assertSame([['warning', 'Guard health check error : openstack unreachable']], $this->logsOf($backup));
    }

    public function testGuardHealthCheckLogsFailedCleanupRetry(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_MYSQL);
        $source = $this->sourceStub();
        $source->method('isLocallyCleaned')->willReturn(false);
        $source->method('cleanupLocal')->willThrowException(new RuntimeException('busy'));
        $event = $this->buildGuardEvent($backup);

        $this->buildSubscriber(sourceRegistry: $this->sourceRegistryWith($source), logger: $this->recordingBackupLogger())->guardHealthCheck($event);

        $this->assertTrue($event->isBlocked());
        $this->assertSame([['error', 'Temporary backup still exists'], ['warning', 'Retry cleanup failed: busy']], $this->logsOf($backup));
    }

    public function testGuardForgetRetriesRcloneHealthCheckAndLogsItsFailure(): void
    {
        $backup = $this->buildBackup(Storage::TYPE_RCLONE, BackupConfiguration::TYPE_RCLONE);
        $backend = $this->createMock(StorageBackendInterface::class);
        $backend->expects($this->once())->method('healthCheck')->willThrowException(new RuntimeException('rclone timeout'));
        $event = $this->buildGuardEvent($backup);

        $this->buildSubscriber(storageRegistry: $this->storageRegistryWith($backend), logger: $this->recordingBackupLogger())->guardForget($event);

        $this->assertTrue($event->isBlocked());
        $this->assertSame([
            ['error', 'Rclone size not set from health check. Retry health check'],
            ['warning', 'Retry health check failed: rclone timeout'],
        ], $this->logsOf($backup));
    }

    public function testGuardForgetAllowsMeasuredBackups(): void
    {
        $restic = $this->buildBackup(Storage::TYPE_RESTIC, BackupConfiguration::TYPE_MYSQL)->setResticSize(10);
        $rclone = $this->buildBackup(Storage::TYPE_RCLONE, BackupConfiguration::TYPE_RCLONE)->setSize(10);
        $resticEvent = $this->buildGuardEvent($restic);
        $rcloneEvent = $this->buildGuardEvent($rclone);

        $this->buildSubscriber()->guardForget($resticEvent);
        $this->buildSubscriber()->guardForget($rcloneEvent);

        $this->assertFalse($resticEvent->isBlocked());
        $this->assertFalse($rcloneEvent->isBlocked());
    }

    public function testSubscribedEventsContainsHealthCheckGuardWithCorrectedSpelling(): void
    {
        $events = BackupSubscriber::getSubscribedEvents();

        self::assertSame('guardHealthCheck', $events['workflow.backup.guard.health_check']);
        self::assertSame('onHealthCheck', $events['workflow.backup.enter.health_check']);
    }

    private function buildBackup(string $storageType, string $backupType): Backup
    {
        $storage = new Storage()->setType($storageType);
        $configuration = new BackupConfiguration()
            ->setName('cfg')
            ->setStorage($storage)
            ->setType($backupType);

        return new Backup()->setBackupConfiguration($configuration);
    }

    private function buildEvent(Backup $backup): Event
    {
        return new Event(
            $backup,
            new Marking([$backup->getCurrentPlace() => 1]),
            new Transition('upload', 'download', 'upload'),
            $this->createMock(WorkflowInterface::class),
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    private function buildFailedEvent(Backup $backup, array $context = []): EnterEvent
    {
        return new EnterEvent(
            $backup,
            new Marking([$backup->getCurrentPlace() => 1]),
            new Transition('failed', 'download', 'failed'),
            $this->createStub(WorkflowInterface::class),
            $context,
        );
    }

    private function buildGuardEvent(Backup $backup): GuardEvent
    {
        return new GuardEvent(
            $backup,
            new Marking([$backup->getCurrentPlace() => 1]),
            new Transition('start', 'initialized', 'start'),
            $this->createMock(WorkflowInterface::class),
        );
    }

    private function buildSubscriber(
        ?BackupSourceRegistry $sourceRegistry = null,
        ?StorageBackendRegistry $storageRegistry = null,
        ?MailerService $mailer = null,
        ?BackupRepository $repository = null,
        ?BackupLogger $logger = null,
    ): BackupSubscriber {
        return new BackupSubscriber(
            $sourceRegistry ?? $this->createMock(BackupSourceRegistry::class),
            $storageRegistry ?? $this->createMock(StorageBackendRegistry::class),
            $logger ?? $this->createMock(BackupLogger::class),
            $mailer ?? $this->createMock(MailerService::class),
            $repository ?? $this->createMock(BackupRepository::class),
        );
    }
}
