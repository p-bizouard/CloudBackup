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

    public function testSuccessStateSetsCurrentPlaceBackuped(): void
    {
        $backup = BackupFactory::new()->success()->create();

        $this->assertSame('backuped', $backup->_real()->getCurrentPlace());
    }

    public function testFailedStateSetsCurrentPlaceFailed(): void
    {
        $backup = BackupFactory::new()->failed()->create();

        $this->assertSame('failed', $backup->_real()->getCurrentPlace());
    }

    public function testRunningStateSetsCurrentPlaceDump(): void
    {
        $backup = BackupFactory::new()->running()->create();

        $this->assertSame('dump', $backup->_real()->getCurrentPlace());
    }
}
