<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Tests\KernelTestCase;

final class BackupFactoryTest extends KernelTestCase
{
    public function testCreateOnePersistsBackup(): void
    {
        $backup = BackupFactory::createOne();

        $this->assertNotNull($backup->getId());
        $this->assertNotEmpty($backup->_real()->getCurrentPlace());
        $this->assertNotNull($backup->_real()->getBackupConfiguration());
    }
}
