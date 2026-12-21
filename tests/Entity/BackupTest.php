<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Backup;
use App\Entity\BackupConfiguration;
use App\Entity\Log;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BackupTest extends TestCase
{
    private function backupForConfiguration(string $slug): Backup
    {
        $configuration = (new BackupConfiguration())->setSlug($slug);
        $backup = (new Backup())->setBackupConfiguration($configuration);
        $backup->setCreatedAt(new DateTimeImmutable('2026-02-03 04:05:06'));

        return $backup;
    }

    public function testDefaults(): void
    {
        $backup = new Backup();

        $this->assertNull($backup->getId());
        $this->assertNull($backup->getBackupConfiguration());
        $this->assertSame('initialized', $backup->getCurrentPlace());
        $this->assertCount(0, $backup->getLogs());
        $this->assertSame('warning', $backup->getBootstrapColor());
        $this->assertSame('', $backup->getLogsForReport());
    }

    public function testNameWithAndWithoutTimestamp(): void
    {
        $backup = $this->backupForConfiguration('db-prod');

        $this->assertSame('db-prod-2026-02-03', $backup->getName());
        $this->assertSame('db-prod', $backup->getName(false));
        $this->assertSame('db-prod-2026-02-03', (string) $backup);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function placeProvider(): iterable
    {
        yield 'dump' => ['dump', 'info'];
        yield 'backuped' => ['backuped', 'success'];
        yield 'failed' => ['failed', 'danger'];
        yield 'other place falls back' => ['uploaded', 'warning'];
    }

    #[DataProvider('placeProvider')]
    public function testBootstrapColorFollowsCurrentPlace(string $place, string $color): void
    {
        $backup = (new Backup())->setCurrentPlace($place);

        $this->assertSame($place, $backup->getCurrentPlace());
        $this->assertSame($color, $backup->getBootstrapColor());
        $this->assertSame($color, Backup::staticBootstrapColor($place));
    }

    public function testAddLogSetsOwningSideOnce(): void
    {
        $backup = new Backup();
        $log = new Log();

        $backup->addLog($log);
        $backup->addLog($log);

        $this->assertCount(1, $backup->getLogs());
        $this->assertSame($backup, $log->getBackup());
    }

    public function testRemoveLogClearsOwningSide(): void
    {
        $backup = new Backup();
        $log = new Log();
        $backup->addLog($log);

        $backup->removeLog($log);

        $this->assertCount(0, $backup->getLogs());
        $this->assertNull($log->getBackup());
    }

    public function testRemoveLogKeepsOwningSideWhenReassigned(): void
    {
        $backup = new Backup();
        $other = new Backup();
        $log = new Log();
        $backup->addLog($log);
        $log->setBackup($other);

        $backup->removeLog($log);

        $this->assertSame($other, $log->getBackup());
    }

    public function testLogsForReportColorsEachMessage(): void
    {
        $backup = new Backup();
        $backup->addLog((new Log())->setLevel(Log::LOG_ERROR)->setMessage('disk full'));
        $backup->addLog((new Log())->setLevel(Log::LOG_INFO)->setMessage('retrying'));

        $this->assertSame(
            "<pre style=\"color:red\">disk full</pre>\n<pre style=\"color:black\">retrying</pre>",
            $backup->getLogsForReport()
        );
    }

    public function testSizeAndChecksumAccessorsRoundTrip(): void
    {
        $backup = (new Backup())
            ->setOsImageId('img-42')
            ->setChecksum('sha256:abc')
            ->setSize(100)
            ->setResticSize(200)
            ->setResticDedupSize(300)
            ->setResticTotalSize(400)
            ->setResticTotalDedupSize(500)
            ->setKopiaSize(600)
            ->setKopiaTotalSize(700)
            ->setKopiaTotalDedupSize(800);

        $this->assertSame('img-42', $backup->getOsImageId());
        $this->assertSame('sha256:abc', $backup->getChecksum());
        $this->assertSame(100, $backup->getSize());
        $this->assertSame(200, $backup->getResticSize());
        $this->assertSame(300, $backup->getResticDedupSize());
        $this->assertSame(400, $backup->getResticTotalSize());
        $this->assertSame(500, $backup->getResticTotalDedupSize());
        $this->assertSame(600, $backup->getKopiaSize());
        $this->assertSame(700, $backup->getKopiaTotalSize());
        $this->assertSame(800, $backup->getKopiaTotalDedupSize());
    }
}
