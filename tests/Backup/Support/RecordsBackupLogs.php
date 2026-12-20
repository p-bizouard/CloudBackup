<?php

declare(strict_types=1);

namespace App\Tests\Backup\Support;

use App\Backup\Logging\BackupLogger;
use App\Entity\Backup;
use App\Entity\Log;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;

trait RecordsBackupLogs
{
    private function recordingBackupLogger(): BackupLogger
    {
        return new BackupLogger(new NullLogger(), $this->createStub(EntityManagerInterface::class));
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

    /**
     * @return list<?string>
     */
    private function levelsOf(Backup $backup): array
    {
        return array_column($this->logsOf($backup), 0);
    }
}
