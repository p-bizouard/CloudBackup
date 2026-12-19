<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Backup;
use App\Entity\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LogTest extends TestCase
{
    public function testAccessorsRoundTrip(): void
    {
        $backup = new Backup();
        $log = (new Log())
            ->setId(12)
            ->setMessage('Snapshot done')
            ->setLevel(Log::LOG_INFO)
            ->setBackup($backup);

        $this->assertSame(12, $log->getId());
        $this->assertSame('Snapshot done', $log->getMessage());
        $this->assertSame('info', $log->getLevel());
        $this->assertSame($backup, $log->getBackup());
        $this->assertSame('info - Snapshot done', (string) $log);
    }

    /**
     * @return iterable<string, array{?string, ?string, ?string}>
     */
    public static function levelProvider(): iterable
    {
        yield 'error' => [Log::LOG_ERROR, 'danger', 'red'];
        yield 'warning' => [Log::LOG_WARNING, 'warning', 'orange'];
        yield 'notice' => [Log::LOG_NOTICE, 'secondary', 'black'];
        yield 'info' => [Log::LOG_INFO, 'info', 'black'];
        yield 'unknown' => ['debug', null, null];
        yield 'null' => [null, null, null];
    }

    #[DataProvider('levelProvider')]
    public function testColorsByLevel(?string $level, ?string $bootstrapColor, ?string $messageColor): void
    {
        $log = (new Log())->setLevel($level);

        $this->assertSame($bootstrapColor, $log->getBootstrapColor());
        $this->assertSame($messageColor, $log->getMessageColor());
    }
}
