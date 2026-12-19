<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Tests\KernelTestCase;

final class BackupConfigurationFactoryTest extends KernelTestCase
{
    public function testCreateOnePersistsBackupConfiguration(): void
    {
        $config = BackupConfigurationFactory::createOne();

        $this->assertNotNull($config->getId());
        $this->assertNotNull($config->_real()->getName());
        $this->assertNotEmpty($config->_real()->getType());
        $this->assertNotNull($config->_real()->getStorage());
    }
}
