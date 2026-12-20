<?php

declare(strict_types=1);

namespace App\Tests\Handler;

use App\Entity\Log;
use App\Handler\MonologDoctrineHandler;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;

final class MonologDoctrineHandlerTest extends TestCase
{
    public function testPersistsRecordsOfTheDatabaseChannel(): void
    {
        $persisted = [];
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->exactly(2))->method('persist')->willReturnCallback(static function (Log $log) use (&$persisted): void {
            $persisted[] = $log;
        });
        $entityManager->expects($this->exactly(2))->method('flush');
        $monologDoctrineHandler = new MonologDoctrineHandler($entityManager);

        $monologDoctrineHandler->handle(new LogRecord(new DateTimeImmutable(), 'database', Level::Error, 'restic check failed'));
        $monologDoctrineHandler->handle(new LogRecord(new DateTimeImmutable(), 'database', Level::Info, 'snapshot saved'));

        $this->assertSame(['restic check failed', 'snapshot saved'], array_map(static fn (Log $log): ?string => $log->getMessage(), $persisted));
        $this->assertSame(['ERROR', 'INFO'], array_map(static fn (Log $log): ?string => $log->getLevel(), $persisted));
    }

    public function testIgnoresOtherChannels(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');
        $entityManager->expects($this->never())->method('flush');

        new MonologDoctrineHandler($entityManager)->handle(new LogRecord(new DateTimeImmutable(), 'app', Level::Error, 'not for the database'));
    }
}
