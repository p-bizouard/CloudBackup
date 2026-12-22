<?php

namespace App\Backup\Logging;

use App\Entity\Backup;
use App\Entity\BackupConfiguration;
use App\Entity\Log;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;

class BackupLogger
{
    private const array PSR_LEVEL_MAP = [
        Log::LOG_ERROR => 'error',
        Log::LOG_WARNING => 'warning',
        Log::LOG_INFO => 'info',
        Log::LOG_NOTICE => 'notice',
    ];

    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly EntityManagerInterface $entityManager,
        private readonly SecretRedactor $secretRedactor = new SecretRedactor(),
    ) {
    }

    /**
     * Stores the message in the backup's logs (shown in the admin and in failure reports).
     */
    public function log(Backup $backup, string $level, string $message): void
    {
        if (!isset(self::PSR_LEVEL_MAP[$level])) {
            throw new InvalidArgumentException(\sprintf('Unsupported log level: %s', $level));
        }

        $message = $this->redact($backup, $message);

        $psrMethod = self::PSR_LEVEL_MAP[$level];
        $this->logger->{$psrMethod}($message);

        $log = new Log();
        $log->setLevel($level);
        $log->setMessage($message);

        $backup->addLog($log);

        $this->entityManager->persist($log);
        $this->entityManager->persist($backup);
        $this->entityManager->flush();
    }

    /**
     * Traces the workflow mechanics (guards, transitions, method calls) to the application log only:
     * they are not stored with the backup, so they stay out of the admin and of failure reports.
     */
    public function debug(Backup $backup, string $message): void
    {
        $this->logger->debug($this->redact($backup, $message));
    }

    public function formatParameters(mixed $parameters): string
    {
        return strip_tags(json_encode($parameters, \JSON_PRETTY_PRINT));
    }

    private function redact(Backup $backup, string $message): string
    {
        $configuration = $backup->getBackupConfiguration();

        return $this->secretRedactor->redact(
            $message,
            $configuration instanceof BackupConfiguration ? $configuration->getSecrets() : [],
        );
    }
}
