<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Tests\KernelTestCase;

final class LogFactoryTest extends KernelTestCase
{
    public function testCreateOnePersistsLog(): void
    {
        $log = LogFactory::createOne();

        $this->assertNotNull($log->getId());
        $this->assertNotEmpty($log->getMessage());
        $this->assertNotEmpty($log->getLevel());
        $this->assertNotNull($log->getBackup());
    }
}
