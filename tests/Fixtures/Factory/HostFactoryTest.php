<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Tests\KernelTestCase;

final class HostFactoryTest extends KernelTestCase
{
    public function testCreateOnePersistsHost(): void
    {
        $host = HostFactory::createOne();

        $this->assertNotNull($host->getId());
        $this->assertNotNull($host->_real()->getName());
        $this->assertNotNull($host->_real()->getIp());
        $this->assertNotNull($host->_real()->getLogin());
    }
}
