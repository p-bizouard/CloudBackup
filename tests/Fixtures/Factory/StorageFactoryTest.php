<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Entity\Storage;
use App\Tests\KernelTestCase;

final class StorageFactoryTest extends KernelTestCase
{
    public function testCreateOnePersistsStorage(): void
    {
        $storage = StorageFactory::createOne();

        $this->assertNotNull($storage->getId());
        $this->assertNotNull($storage->_real()->getName());
        $this->assertNotNull($storage->_real()->getType());
    }

    public function testResticStateSetsTypeRestic(): void
    {
        $storage = StorageFactory::new()->restic()->create();

        $this->assertSame(Storage::TYPE_RESTIC, $storage->_real()->getType());
    }

    public function testRcloneStateSetsTypeRclone(): void
    {
        $storage = StorageFactory::new()->rclone()->create();

        $this->assertSame(Storage::TYPE_RCLONE, $storage->_real()->getType());
    }

    public function testKopiaStateSetsTypeKopia(): void
    {
        $storage = StorageFactory::new()->kopia()->create();

        $this->assertSame(Storage::TYPE_KOPIA, $storage->_real()->getType());
    }
}
