<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Tests\KernelTestCase;

final class OSInstanceFactoryTest extends KernelTestCase
{
    public function testCreateOnePersistsOSInstance(): void
    {
        $osInstance = OSInstanceFactory::createOne();

        $this->assertNotNull($osInstance->getId());
        $this->assertNotNull($osInstance->_real()->getName());
        $this->assertNotNull($osInstance->_real()->getOSRegionName());
        $this->assertNotNull($osInstance->_real()->getOSProject());
    }
}
