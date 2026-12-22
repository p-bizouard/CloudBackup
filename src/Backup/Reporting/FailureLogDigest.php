<?php

namespace App\Backup\Reporting;

use App\Entity\Backup;
use App\Entity\Log;

/**
 * Condenses a failed backup's logs into what a failure report needs: its errors and warnings,
 * oldest first, each distinct message once with how many times it occurred.
 */
final class FailureLogDigest
{
    public const int MAX_ENTRIES = 20;

    private const array REPORTED_LEVELS = [Log::LOG_ERROR, Log::LOG_WARNING];

    /** Logged on every failure: the report's subject already says it. */
    private const string GENERIC_FAILURE_MESSAGE = 'Backup failed';

    /** Timestamp rclone, restic and kopia put in each stderr line, e.g. "2026/12/21 03:03:12 ". */
    private const string LINE_TIMESTAMP = '#\b\d{4}[/-]\d{2}[/-]\d{2}[ T]\d{2}:\d{2}:\d{2}(?:\.\d+)?Z?\s+#';

    /**
     * @return list<array{level: string, message: string, count: int}>
     */
    public function digest(Backup $backup): array
    {
        $entries = [];
        foreach ($this->chronologicalLogs($backup) as $log) {
            $level = (string) $log->getLevel();
            if (!\in_array($level, self::REPORTED_LEVELS, true) || self::GENERIC_FAILURE_MESSAGE === $log->getMessage()) {
                continue;
            }

            $message = $this->compact((string) $log->getMessage());
            $key = $level."\0".$message;
            if (isset($entries[$key])) {
                ++$entries[$key]['count'];
                continue;
            }
            $entries[$key] = ['level' => $level, 'message' => $message, 'count' => 1];
        }

        // The most recent entries are the ones that explain the failure.
        return \array_slice(array_values($entries), -self::MAX_ENTRIES);
    }

    /**
     * The collection is ordered by id descending when loaded from the database, but in insertion
     * order when the logs were added during this run: sort it so the report always reads forwards.
     *
     * @return list<Log>
     */
    private function chronologicalLogs(Backup $backup): array
    {
        $logs = array_values($backup->getLogs()->toArray());
        usort($logs, static fn (Log $a, Log $b): int => ($a->getId() ?? \PHP_INT_MAX) <=> ($b->getId() ?? \PHP_INT_MAX));

        return $logs;
    }

    /**
     * Drops the timestamp of each line and keeps each distinct line once, so a command
     * retried three times reports its error once rather than three times.
     */
    private function compact(string $message): string
    {
        $lines = [];
        foreach (preg_split('/\R/', trim($message)) ?: [] as $line) {
            $line = rtrim((string) preg_replace(self::LINE_TIMESTAMP, '', $line));
            if ('' === $line) {
                continue;
            }
            $lines[$line] = ($lines[$line] ?? 0) + 1;
        }

        $compacted = [];
        foreach ($lines as $line => $count) {
            $compacted[] = $count > 1 ? \sprintf('%s (×%d)', $line, $count) : (string) $line;
        }

        return implode("\n", $compacted);
    }
}
