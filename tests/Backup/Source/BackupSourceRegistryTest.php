<?php

declare(strict_types=1);

namespace App\Tests\Backup\Source;

use App\Backup\Source\BackupSourceInterface;
use App\Backup\Source\BackupSourceRegistry;
use App\Entity\BackupConfiguration;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class BackupSourceRegistryTest extends TestCase
{
    private function sourceSupporting(bool $supports): BackupSourceInterface
    {
        $source = $this->createStub(BackupSourceInterface::class);
        $source->method('supports')->willReturn($supports);

        return $source;
    }

    public function testReturnsFirstSupportingSource(): void
    {
        $first = $this->sourceSupporting(true);
        $second = $this->sourceSupporting(true);
        $registry = new BackupSourceRegistry([$this->sourceSupporting(false), $first, $second]);

        $this->assertSame($first, $registry->forConfiguration(new BackupConfiguration()->setType(BackupConfiguration::TYPE_MYSQL)));
    }

    public function testThrowsWhenNoSourceSupportsTheType(): void
    {
        $registry = new BackupSourceRegistry([$this->sourceSupporting(false)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No backup source supports type "sftp"');

        $registry->forConfiguration(new BackupConfiguration()->setType(BackupConfiguration::TYPE_SFTP));
    }
}
