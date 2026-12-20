<?php

declare(strict_types=1);

namespace App\Tests\Backup\Storage;

use App\Backup\Storage\StorageBackendInterface;
use App\Backup\Storage\StorageBackendRegistry;
use App\Entity\Storage;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class StorageBackendRegistryTest extends TestCase
{
    private function backendSupporting(bool $supports): StorageBackendInterface
    {
        $backend = $this->createStub(StorageBackendInterface::class);
        $backend->method('supports')->willReturn($supports);

        return $backend;
    }

    public function testReturnsFirstSupportingBackend(): void
    {
        $storageBackend = $this->backendSupporting(true);
        $storageBackendRegistry = new StorageBackendRegistry([$this->backendSupporting(false), $storageBackend, $this->backendSupporting(true)]);

        $this->assertSame($storageBackend, $storageBackendRegistry->forStorage(new Storage()->setType(Storage::TYPE_RESTIC)));
    }

    public function testThrowsWhenNoBackendSupportsTheStorage(): void
    {
        $storageBackendRegistry = new StorageBackendRegistry([$this->backendSupporting(false)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No storage backend supports storage type "kopia"');

        $storageBackendRegistry->forStorage(new Storage()->setType(Storage::TYPE_KOPIA));
    }
}
