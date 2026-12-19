<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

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
}
