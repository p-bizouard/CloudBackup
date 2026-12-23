<?php

namespace App\Service;

use App\Backup\Logging\BackupLogger;
use App\Backup\Process\ProcessExecutionException;
use App\Backup\Workflow\BackupFailure;
use App\Entity\Backup;
use App\Entity\BackupConfiguration;
use App\Entity\Log;
use App\Repository\BackupRepository;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Symfony\Component\Workflow\Registry;
use Symfony\Component\Workflow\WorkflowInterface;

final class BackupService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Registry $workflowRegistry,
        private readonly BackupRepository $backupRepository,
        private readonly BackupLogger $backupLogger,
    ) {
    }

    public function initBackup(BackupConfiguration $backupConfiguration): void
    {
        $now = new DateTime();
        $backup = $this->findOrCreateBackup($backupConfiguration);

        if ($this->isTerminalForToday($backup, $backupConfiguration, $now)) {
            return;
        }

        $workflow = $this->workflowRegistry->get($backup);

        $this->backupLogger->debug($backup, \sprintf('call %s::%s. CurrentState : %s', self::class, __FUNCTION__, $backup->getCurrentPlace()));

        if ('backuped' === $backup->getCurrentPlace()) {
            $backup = new Backup();
            $backup->setBackupConfiguration($backupConfiguration);
        } elseif ('initialized' !== $backup->getCurrentPlace()) {
            $this->backupLogger->log($backup, Log::LOG_NOTICE, \sprintf('Resume backup with current state %s', $backup->getCurrentPlace()));

            $isStale = $backup->getCreatedAt()->format('Y-m-d') !== $now->format('Y-m-d')
                && BackupConfiguration::PERIODICITY_DAILY === $backupConfiguration->getPeriodicity();

            if ($isStale) {
                $this->backupLogger->log($backup, Log::LOG_WARNING, \sprintf('Backup still at step %s from a previous day: marked as failed', $backup->getCurrentPlace()));
                if ('failed' !== $backup->getCurrentPlace()) {
                    $workflow->apply($backup, 'failed', [BackupFailure::STEP_CONTEXT => $backup->getCurrentPlace()]);
                    $this->entityManager->persist($backup);
                    $this->entityManager->flush();
                }

                $backup = new Backup();
                $backup->setBackupConfiguration($backupConfiguration);
            }
        }

        if ($this->applyEach($backup, $workflow, ['start'])) {
            $this->applyFirstPossible($backup, $workflow, ['upload', 'dump']);
        }

        $this->entityManager->persist($backup);
        $this->entityManager->flush();
    }

    public function performBackup(BackupConfiguration $backupConfiguration): void
    {
        $backup = $this->findLatestBackupOrFail($backupConfiguration);

        if ($this->isTerminalForToday($backup, $backupConfiguration, new DateTime())) {
            return;
        }

        $workflow = $this->workflowRegistry->get($backup);

        $this->backupLogger->debug($backup, \sprintf('call %s::%s. CurrentState : %s', self::class, __FUNCTION__, $backup->getCurrentPlace()));

        $this->applyEach($backup, $workflow, ['download', 'upload', 'cleanup']);

        $this->entityManager->persist($backup);
        $this->entityManager->flush();
    }

    public function completeBackup(BackupConfiguration $backupConfiguration): void
    {
        $backup = $this->findLatestBackupOrFail($backupConfiguration);

        if ($this->isTerminalForToday($backup, $backupConfiguration, new DateTime())) {
            return;
        }

        $workflow = $this->workflowRegistry->get($backup);

        $this->backupLogger->debug($backup, \sprintf('call %s::%s. CurrentState : %s', self::class, __FUNCTION__, $backup->getCurrentPlace()));

        $this->applyEach($backup, $workflow, ['health_check', 'forget', 'backuped']);

        $this->entityManager->persist($backup);
        $this->entityManager->flush();
    }

    /**
     * A backup in a terminal place (failed/backuped) for today's daily run is "done":
     * the hourly poller should skip it silently rather than re-entering the workflow
     * and emitting a NOTICE log line each pass.
     */
    private function isTerminalForToday(Backup $backup, BackupConfiguration $backupConfiguration, DateTime $now): bool
    {
        if (BackupConfiguration::PERIODICITY_DAILY !== $backupConfiguration->getPeriodicity()) {
            return false;
        }

        if (!\in_array($backup->getCurrentPlace(), ['failed', 'backuped'], true)) {
            return false;
        }

        return $backup->getCreatedAt()?->format('Y-m-d') === $now->format('Y-m-d');
    }

    public function applyWorkflow(Backup $backup, string $transition): void
    {
        $workflow = $this->workflowRegistry->get($backup);
        $workflow->apply($backup, $transition);

        $this->entityManager->persist($backup);
        $this->entityManager->flush();
    }

    private function findOrCreateBackup(BackupConfiguration $backupConfiguration): Backup
    {
        $backup = $this->backupRepository->findOneBy(
            ['backupConfiguration' => $backupConfiguration],
            ['id' => 'DESC'],
        );

        if (null === $backup) {
            $backup = new Backup();
            $backup->setBackupConfiguration($backupConfiguration);
        }

        return $backup;
    }

    private function findLatestBackupOrFail(BackupConfiguration $backupConfiguration): Backup
    {
        $backup = $this->backupRepository->findOneBy(
            ['backupConfiguration' => $backupConfiguration],
            ['id' => 'DESC'],
        );

        if (null === $backup) {
            throw new Exception(\sprintf('No backup found: %s', $backupConfiguration->getName()));
        }

        return $backup;
    }

    /**
     * @param list<string> $transitions
     */
    private function applyEach(Backup $backup, WorkflowInterface $workflow, array $transitions): bool
    {
        foreach ($transitions as $transition) {
            if (null === $this->tryApply($backup, $workflow, $transition)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<string> $transitions
     */
    private function applyFirstPossible(Backup $backup, WorkflowInterface $workflow, array $transitions): void
    {
        foreach ($transitions as $transition) {
            if (false !== $this->tryApply($backup, $workflow, $transition)) {
                return;
            }
        }
    }

    /**
     * @return bool|null true when applied, false when not possible, null when it failed
     */
    private function tryApply(Backup $backup, WorkflowInterface $workflow, string $transition): ?bool
    {
        try {
            if (!$workflow->can($backup, $transition)) {
                return false;
            }

            $workflow->apply($backup, $transition);

            return true;
        } catch (Exception $exception) {
            $this->failWorkflow($backup, $workflow, $exception, $transition);

            return null;
        }
    }

    private function failWorkflow(Backup $backup, WorkflowInterface $workflow, Exception $exception, string $failedStep): void
    {
        $this->backupLogger->log($backup, Log::LOG_ERROR, \sprintf('An error occured : %s', ProcessExecutionException::summaryOf($exception)));

        if ($workflow->can($backup, 'failed')) {
            $workflow->apply($backup, 'failed', [BackupFailure::STEP_CONTEXT => $failedStep]);
        }
    }
}
