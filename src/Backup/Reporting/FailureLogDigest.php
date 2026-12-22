<?php

namespace App\Backup\Reporting;

use App\Entity\Backup;
use App\Entity\Log;
use App\EventSubscriber\BackupSubscriber;

final class FailureLogDigest
{
    public const int MAX_ENTRIES = 20;

    private const array REPORTED_LEVELS = [Log::LOG_ERROR, Log::LOG_WARNING];

    private const string LINE_TIMESTAMP = '#\b\d{4}[/-]\d{2}[/-]\d{2}[ T]\d{2}:\d{2}:\d{2}(?:\.\d+)?Z?\s+#';

    /**
     * @return array{entries: list<array{level: string, message: string, count: int}>, omitted: int}
     */
    public function digest(Backup $backup): array
    {
        $entries = [];
        foreach ($this->chronologicalLogs($backup) as $log) {
            $level = (string) $log->getLevel();
            if (!\in_array($level, self::REPORTED_LEVELS, true) || BackupSubscriber::FAILURE_LOG_MESSAGE === $log->getMessage()) {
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

        return [
            'entries' => \array_slice(array_values($entries), -self::MAX_ENTRIES),
            'omitted' => max(0, \count($entries) - self::MAX_ENTRIES),
        ];
    }

    /**
     * @return list<Log>
     */
    private function chronologicalLogs(Backup $backup): array
    {
        $logs = array_values($backup->getLogs()->toArray());
        usort($logs, static fn (Log $a, Log $b): int => ($a->getId() ?? \PHP_INT_MAX) <=> ($b->getId() ?? \PHP_INT_MAX));

        return $logs;
    }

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
