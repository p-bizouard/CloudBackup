<?php

declare(strict_types=1);

namespace App\Tests\Backup\Reporting;

use App\Backup\Reporting\FailureLogDigest;
use App\Entity\Backup;
use App\Entity\Log;
use PHPUnit\Framework\TestCase;

final class FailureLogDigestTest extends TestCase
{
    private function log(string $level, string $message, ?int $id = null): Log
    {
        return new Log()->setId($id)->setLevel($level)->setMessage($message);
    }

    public function testKeepsOnlyErrorsAndWarningsWithoutTheGenericFailure(): void
    {
        $backup = new Backup();
        $backup->addLog($this->log(Log::LOG_INFO, 'Run `rclone sync`'));
        $backup->addLog($this->log(Log::LOG_NOTICE, 'Dump done'));
        $backup->addLog($this->log(Log::LOG_WARNING, 'Download not completed'));
        $backup->addLog($this->log(Log::LOG_ERROR, 'disk full'));
        $backup->addLog($this->log(Log::LOG_ERROR, 'Backup failed'));

        $this->assertSame([
            ['level' => 'warning', 'message' => 'Download not completed', 'count' => 1],
            ['level' => 'error', 'message' => 'disk full', 'count' => 1],
        ], new FailureLogDigest()->digest($backup)['entries']);
    }

    public function testCountsRepeatedMessagesAndReadsOldestFirstWhateverTheCollectionOrder(): void
    {
        $backup = new Backup();
        foreach ([
            [5, Log::LOG_WARNING, 'Backup still at step download from a previous day: marked as failed'],
            [4, Log::LOG_WARNING, 'Backup not downloaded : 192kB < 196kB'],
            [3, Log::LOG_WARNING, 'Download not completed'],
            [2, Log::LOG_WARNING, 'Backup not downloaded : 192kB < 196kB'],
            [1, Log::LOG_WARNING, 'Download not completed'],
        ] as [$id, $level, $message]) {
            $backup->addLog($this->log($level, $message, $id));
        }

        $this->assertSame([
            ['level' => 'warning', 'message' => 'Download not completed', 'count' => 2],
            ['level' => 'warning', 'message' => 'Backup not downloaded : 192kB < 196kB', 'count' => 2],
            ['level' => 'warning', 'message' => 'Backup still at step download from a previous day: marked as failed', 'count' => 1],
        ], new FailureLogDigest()->digest($backup)['entries']);
    }

    public function testCompactsRetriedStderrLines(): void
    {
        $stderr = <<<'TXT'
            Error executing backup - rclone sync - 2026/12/21 03:03:12 ERROR : x: no space left on device
            2026/12/21 03:03:13 ERROR : x: no space left on device
            2026/12/21 03:03:13 ERROR : Attempt 1/3 failed

            2026/12/21 03:03:14 ERROR : x: no space left on device
            2026/12/21 03:03:15 ERROR : Attempt 2/3 failed
            TXT;
        $backup = new Backup();
        $backup->addLog($this->log(Log::LOG_ERROR, $stderr));

        $this->assertSame(
            "Error executing backup - rclone sync - ERROR : x: no space left on device\nERROR : x: no space left on device (×2)\nERROR : Attempt 1/3 failed\nERROR : Attempt 2/3 failed",
            new FailureLogDigest()->digest($backup)['entries'][0]['message'],
        );
    }

    public function testKeepsOnlyTheMostRecentEntriesAndCountsTheOthers(): void
    {
        $backup = new Backup();
        for ($i = 1; $i <= FailureLogDigest::MAX_ENTRIES + 5; ++$i) {
            $backup->addLog($this->log(Log::LOG_ERROR, 'error '.$i, $i));
        }

        $digest = new FailureLogDigest()->digest($backup);

        $this->assertCount(FailureLogDigest::MAX_ENTRIES, $digest['entries']);
        $this->assertSame('error 6', $digest['entries'][0]['message']);
        $this->assertSame('error 25', $digest['entries'][FailureLogDigest::MAX_ENTRIES - 1]['message']);
        $this->assertSame(5, $digest['omitted']);
    }

    public function testOmitsNothingWhenExactlyAtTheLimit(): void
    {
        $backup = new Backup();
        for ($i = 1; $i <= FailureLogDigest::MAX_ENTRIES; ++$i) {
            $backup->addLog($this->log(Log::LOG_WARNING, 'warning '.$i, $i));
        }

        $digest = new FailureLogDigest()->digest($backup);

        $this->assertCount(FailureLogDigest::MAX_ENTRIES, $digest['entries']);
        $this->assertSame(0, $digest['omitted']);
    }
}
